<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Latte\Engine as LatteEngine;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter as UiPresenter;
use Nette\Application\UI\Template as UiTemplate;
use Nette\Application\UI\TemplateFactory as UiTemplateFactory;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderContextFact;
use OriPhpstan\Nette\Latte\Bridge\SetFileFact;
use OriPhpstan\Nette\Latte\Locator\TemplateLocators;
use OriPhpstan\Nette\Latte\Packages\Datagrid\DatagridModel;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\OpaqueCall;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Compose\TraceHooks;
use OriPhpstan\Trace\Compose\ValueId;
use OriPhpstan\Trace\Compose\Values;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Summary\BodyNodes;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\Support\FileReplacement;
use PhpParser\Node;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignOp\Coalesce;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\StaticVar;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ArrayType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use WeakReference;
use function array_diff;
use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_merge;
use function array_unique;
use function array_values;
use function assert;
use function count;
use function explode;
use function get_class;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function ltrim;
use function preg_match;
use function preg_replace;
use function sort;
use function spl_object_id;
use function str_replace;
use function strlen;
use function strncmp;
use function strpos;
use function strtolower;
use function substr;

/**
 * The effects of one statement on the template objects of the Latte domain, for the class a body is composed for,
 * each object named by where it comes from (the own template, a createTemplate() override's, a local's, in place).
 *
 * @phpstan-type Effect array{kind: 'init', identity: string, fromCreate: bool, creation: Creation|null}|array{kind: 'adopt', identity: string, from: list<string>}|array{kind: 'callable', identity: string, type: TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG, name: string, fact: CallableFact}|array{kind: 'open', identity: string, type: TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG|TemplateRegistry::VARIABLE, reason: CallableFact::OPEN_*}|array{kind: 'setFile', identity: string, path: string|null, argument?: Expr|null}|array{kind: 'render', identity: string, hasFile: bool, path: string|null, params: list<array{string, Type, bool}>|null, added?: list<array{string, Type, bool}>, argument?: Expr|null, how?: string}|array{kind: 'assign', identity: string, name: string, type: Type, part: bool, maybe?: bool, how: string|null}
 * @phpstan-type Binding array{file: string, line: int, call: string, sites: list<DatagridModel::SITE_*>, receivers: list<string>, paths: list<string>, variables: list<array{string, Type, bool}>|null}
 * @phpstan-import-type Creation from TemplateRegistry
 */
final class TemplateEffects
{

	private const CALLABLE_NAME_PATTERN = '~^[a-z_][a-z0-9_]*$~i';

	private const RENDER_METHODS = ['render', 'rendertostring'];

	private const VARIABLE_METHODS = ['setparameters', 'add'];

	private const ENGINE_PREFIX = 'engine:';

	public const PROVIDER_PREFIX = '@provider:';

	private const LATTE_OF_PREFIX = 'latte-of:';

	private const EITHER_PREFIX = 'either:';

	private const HELD_PREFIX = 'held:';

	private const EITHER_SEPARATOR = "\0|";

	private const MAX_CODE = 60;

	private TemplateRecognizer $recognizer;

	private AssignedValueTyper $typer;

	private ScopeValueTyper $valueTyper;

	private TemplatePathResolver $paths;

	private CallResolver $calls;

	private MethodSummaries $summaries;

	/** @var WeakReference<TraceHooks> */
	private WeakReference $hooks;

	/** @var array<string, bool> */
	private array $engineValues = [];

	/** @var array<string, bool> */
	private array $origins = [];

	/** @var array<string, array{receiver: ClassReflection|null, attributed: bool}|null> */
	private array $creators = [];

	/** @var array<string, bool> */
	private array $held = [];

	/** @var list<string> */
	private array $typedFiles = [];

	/** @var array<string, string> */
	private array $unattributed = [];

	/** @var array<string, array{string, string, string}> */
	private array $parameters = [];

	/** @var array<string, true> */
	private array $unattributedEntries = [];

	private TemplateLocators $locators;

	private LocatorQuestions $questions;

	private ReturnedObjectCalls $returnedObjectCalls;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, array{file: string, line: int, locator: string, call: string, targets: list<array{kind: string, path: string}>|null, listings: list<string>, error: string|null, variables: list<string>, inputs: list<string>}> */
	private array $located = [];

	/** @var array<string, Creation> */
	private array $freshCreations = [];

	private ?DatagridModel $datagrid;

	/** @var array<string, Binding> */
	private array $bindings = [];

	/** @var array<int, array{Expr, list<MethodCall|StaticCall>}> */
	private array $namedCalls = [];

	private FileReplacement $replacement;

	public function __construct(
		TemplateRecognizer $recognizer,
		AssignedValueTyper $typer,
		ScopeValueTyper $valueTyper,
		TemplatePathResolver $paths,
		CallResolver $calls,
		MethodSummaries $summaries,
		ReflectionProvider $reflectionProvider,
		TemplateLocators $locators,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->valueTyper = $valueTyper;
		$this->reflectionProvider = $reflectionProvider;
		$this->locators = $locators;
		$this->questions = new LocatorQuestions($typer, $reflectionProvider, $this->replacement);
		$this->datagrid = DatagridModel::installed();
		$this->returnedObjectCalls = new ReturnedObjectCalls();
		$this->recognizer = $recognizer;
		$this->typer = $typer;
		$this->paths = $paths;
		$this->calls = $calls;
		$this->summaries = $summaries;
	}

	/**
	 * The files the types of the receivers judged were read from, those judged no template too.
	 *
	 * @return list<string>
	 */
	public function getTypedFiles(): array
	{
		return array_values(array_unique($this->typedFiles));
	}

	/**
	 * Attaches the hooks whose value() reads the objects an expression may be, `Values` asking them back; held weakly,
	 * as they hold this.
	 */
	public function attach(TraceHooks $hooks): void
	{
		$this->hooks = WeakReference::create($hooks);
	}

	private function hooks(): TraceHooks
	{
		$hooks = $this->hooks->get();
		assert($hooks !== null);

		return $hooks;
	}

	/**
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	public function of(Stmt $stmt, Frame $frame, PathState $state, array &$readSet, bool $callsRead = false): array
	{
		$included = $stmt instanceof Expression
			? ($stmt->expr instanceof Assign ? $stmt->expr->expr : $stmt->expr)
			: null;
		if ($included instanceof Include_) {
			return [];
		}

		if ($stmt instanceof Echo_) {
			$effects = [];
			foreach ($stmt->exprs as $echoed) {
				$this->nested($echoed, null, null, false, true, $frame, $state, $readSet, $callsRead, $effects);
				$render = $this->render($echoed, $frame, $state, $readSet);
				if ($render !== null && $callsRead && $echoed instanceof MethodCall) {
					continue;
				}

				$render ??= $this->stringRender($echoed, $frame, $state);
				foreach ($render === null ? $this->locatedRenders(
					$echoed,
					null,
					$frame,
					$readSet,
				) : [$render] as $effect) {
					$effects[] = $effect;
				}
			}

			return $effects;
		}

		if ($stmt instanceof Expression) {
			$expr = $stmt->expr instanceof Assign ? $stmt->expr->expr : $stmt->expr;
		} elseif ($stmt instanceof Return_) {
			$expr = $stmt->expr;
		} else {
			return [];
		}

		if ($expr === null) {
			return [];
		}

		$this->recordBindings($expr, $stmt, $frame, $readSet);

		$render = $this->render($expr, $frame, $state, $readSet);
		if ($render !== null) {
			$effects = [];
			$this->nested($expr, $expr, null, false, true, $frame, $state, $readSet, $callsRead, $effects);

			return $callsRead && $expr instanceof MethodCall ? $effects : array_merge($effects, [$render]);
		}

		$located = $this->locatedRenders($expr, $stmt, $frame, $readSet);
		if ($located !== []) {
			$effects = [];
			$this->nested($expr, null, null, false, true, $frame, $state, $readSet, $callsRead, $effects);

			return array_merge($effects, $located);
		}

		$nested = $this->nestedRenders(
			$stmt instanceof Expression ? $stmt->expr : $expr,
			$expr,
			$stmt instanceof Expression ? $stmt->expr : null,
			$frame,
			$state,
			$readSet,
			$callsRead,
		);
		$own = $this->statementEffects($stmt, $expr, $frame, $state, $readSet, $callsRead);

		return $nested === [] ? $own : array_merge($nested, $own);
	}

	/**
	 * A template rendered or given a file by a call of a statement where the call is made, which of() with $callsRead
	 * leaves out.
	 *
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	public function callEffects(Expr\CallLike $call, Frame $frame, PathState $state, array &$readSet): array
	{
		$effect = $call instanceof MethodCall
			? $this->render($call, $frame, $state, $readSet) ?? $this->setFile($call, $frame, $state, $readSet)
			: null;

		return $effect === null ? [] : [$effect];
	}

	/**
	 * An assignment nested in a statement where it runs, read as a statement of its own would be.
	 *
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	public function assignmentEffects(Expr $assignment, Frame $frame, PathState $state, array &$readSet): array
	{
		if ($assignment instanceof Assign || $assignment instanceof AssignOp) {
			$effect = $this->assignment($assignment, $frame, $state, $readSet);
			if ($effect !== null) {
				return [$effect];
			}
		}

		if ($assignment instanceof Assign) {
			$init = $this->init($assignment, $frame, $state);

			return $init === null ? $this->escapes($assignment, $frame, $state) : [$init];
		}

		return $assignment instanceof Expr\AssignRef ? $this->escapes($assignment, $frame, $state) : [];
	}

	/**
	 * The template objects rendered or given a file inside the statement, wherever the expression stands but in a
	 * closure, which runs where it is called; in the order PHP evaluates the statement.
	 *
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	private function nestedRenders(
		Expr $root,
		Expr $top,
		?Expr $read,
		Frame $frame,
		PathState $state,
		array &$readSet,
		bool $callsRead
	): array
	{
		$effects = [];
		$this->nested($root, $top, $read, false, false, $frame, $state, $readSet, $callsRead, $effects);

		return $effects;
	}

	/**
	 * The renders and files nested in a node; a file set in a part that may not run (a later operand of `&&`, `??`, an
	 * arm, a nullsafe call's arguments) sets a file no path knows. The statement's own call is read by statementEffects().
	 *
	 * @param list<string> $readSet
	 * @param list<Effect> $effects
	 */
	private function nested(
		Node $node,
		?Expr $top,
		?Expr $read,
		bool $conditional,
		bool $filesOnly,
		Frame $frame,
		PathState $state,
		array &$readSet,
		bool $callsRead,
		array &$effects
	): void
	{
		if ($node instanceof Closure || $node instanceof ArrowFunction || $node instanceof Node\Stmt\Class_) {
			return;
		}

		if (!$filesOnly && $node instanceof Expr && $node !== $top) {
			$render = $this->render($node, $frame, $state, $readSet);
			if ($render !== null) {
				$this->nested($node, $node, $read, $conditional, true, $frame, $state, $readSet, $callsRead, $effects);
				if (!$callsRead || !$node instanceof MethodCall) {
					$effects[] = $render;
				}

				return;
			}
		}

		foreach ($node->getSubNodeNames() as $name) {
			// @phpstan-ignore property.dynamicName
			$sub = $node->$name;
			$runs = $conditional || self::mayNotRun($node, $name);
			foreach (is_array($sub) ? $sub : [$sub] as $child) {
				if ($child instanceof Node) {
					$this->nested(
						$child,
						$top,
						$read,
						$runs,
						$filesOnly,
						$frame,
						$state,
						$readSet,
						$callsRead,
						$effects,
					);
				}
			}
		}

		if (!$callsRead && $node !== $read && $node instanceof MethodCall) {
			$setFile = $this->setFile($node, $frame, $state, $readSet);
			if ($setFile !== null) {
				$effects[] = $conditional || self::mayNotRun($node, 'name')
					? ['kind' => 'setFile', 'identity' => $setFile['identity'], 'path' => null]
					: $setFile;
			}
		}

		if ($filesOnly) {
			return;
		}

		$converted = [];
		if ($node instanceof Expr\Cast\String_) {
			$converted[] = $node->expr;
		} elseif ($node instanceof Node\Scalar\Encapsed) {
			$converted = $node->parts;
		} elseif ($node instanceof BinaryOp\Concat || $node instanceof AssignOp\Concat) {
			$converted = $node instanceof BinaryOp\Concat ? [$node->left, $node->right] : [$node->expr];
		} elseif (
			$node instanceof MethodCall
			&& $node->name instanceof Identifier
			&& $node->name->toLowerString() === '__tostring'
		) {
			$converted[] = $node->var;
		}

		foreach ($converted as $part) {
			$render = $part instanceof Expr ? $this->stringRender($part, $frame, $state) : null;
			if ($render !== null && !($node instanceof Expr\Cast\String_ && $node === $top)) {
				$effects[] = $render;
			}
		}
	}

	private static function mayNotRun(Node $node, string $subNode): bool
	{
		if ($node instanceof Expr\Ternary) {
			return $subNode !== 'cond';
		}

		if (
			$node instanceof BinaryOp\BooleanAnd
			|| $node instanceof BinaryOp\BooleanOr
			|| $node instanceof BinaryOp\LogicalAnd
			|| $node instanceof BinaryOp\LogicalOr
			|| $node instanceof BinaryOp\Coalesce
		) {
			return $subNode === 'right';
		}

		if ($node instanceof Coalesce) {
			return $subNode === 'expr';
		}

		if ($node instanceof Expr\Match_) {
			return $subNode === 'arms';
		}

		if ($subNode === 'var') {
			return false;
		}

		for (
			$current = $node;
			$current instanceof MethodCall
			|| $current instanceof PropertyFetch
			|| $current instanceof ArrayDimFetch
			|| $current instanceof Expr\NullsafeMethodCall
			|| $current instanceof Expr\NullsafePropertyFetch;
			$current = $current->var
		) {
			if ($current instanceof Expr\NullsafeMethodCall || $current instanceof Expr\NullsafePropertyFetch) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	private function statementEffects(
		Stmt $stmt,
		Expr $expr,
		Frame $frame,
		PathState $state,
		array &$readSet,
		bool $callsRead
	): array
	{
		$tags = $this->tagRegistrations($stmt, $expr, $frame, $state, $readSet);
		if ($tags !== null) {
			return $tags;
		}

		if ($stmt instanceof Expression && ($stmt->expr instanceof Assign || $stmt->expr instanceof AssignOp)) {
			$assignment = $this->assignment($stmt->expr, $frame, $state, $readSet);
			if ($assignment !== null) {
				return [$assignment];
			}
		}

		if ($stmt instanceof Expression && ($stmt->expr instanceof Assign || $stmt->expr instanceof Expr\AssignRef)) {
			$init = $stmt->expr instanceof Assign ? $this->init($stmt->expr, $frame, $state) : null;
			if ($init !== null) {
				return [$init];
			}

			$adopted = $stmt->expr instanceof Assign ? $this->adopted($stmt->expr, $frame, $state) : null;
			$escapes = $this->escapes($stmt->expr, $frame, $state);

			if ($adopted === null) {
				return $escapes;
			}

			$kept = [$adopted];
			foreach ($escapes as $escape) {
				if (!in_array($escape['identity'], $adopted['from'], true)) {
					$kept[] = $escape;
				}
			}

			return $kept;
		}

		if (
			!$stmt instanceof Expression
			|| !$stmt->expr instanceof MethodCall
			|| $stmt->expr->isPartialFunctionApplication()
		) {
			return [];
		}

		$call = $stmt->expr;
		$setFile = $this->setFile($call, $frame, $state, $readSet);
		if ($setFile !== null) {
			return $callsRead ? [] : [$setFile];
		}

		if (!$call->name instanceof Identifier) {
			return [];
		}

		$method = strtolower($call->name->toString());
		$receiver = $this->receiver($call->var, $frame, $state);
		if ($receiver === null) {
			return [];
		}

		[$identity, $engine] = $receiver;

		if (in_array($method, self::VARIABLE_METHODS, true)) {
			return $engine ? [] : $this->parameterEffects($method, $call, $identity, $frame, $readSet);
		}

		if ($method !== 'addfilter' && $method !== 'addfilterloader' && $method !== 'addfunction') {
			return [];
		}

		$type = $method === 'addfunction' ? TemplateRegistry::FUNCTION : TemplateRegistry::FILTER;
		$nameExpr = TemplateRecognizer::argValue($call->args, 0, 'name');
		if ($method === 'addfilterloader' || !$nameExpr instanceof String_) {
			return [[
				'kind' => 'open',
				'identity' => $identity,
				'type' => $type,
				'reason' => $method === 'addfilterloader' ? CallableFact::OPEN_LOADER : CallableFact::OPEN_DYNAMIC_NAME,
			]];
		}

		if (preg_match(self::CALLABLE_NAME_PATTERN, $nameExpr->value) !== 1) {
			return [];
		}

		[$kind, $target, $contentAware] = $this->recognizer->classifyFilterCallable(
			TemplateRecognizer::argValue($call->args, 1, 'callback'),
			$frame->getEntryClass(),
			$frame->getLexicalClass(),
			$readSet,
		);

		return [[
			'kind' => 'callable',
			'identity' => $identity,
			'type' => $type,
			'name' => $nameExpr->value,
			'fact' => new CallableFact(
				$nameExpr->value,
				$kind,
				$target,
				$contentAware && $type === TemplateRegistry::FILTER,
				Certainty::HAPPENS,
				[['file' => $frame->getFile(), 'line' => $call->getStartLine()]],
				$kind === CallableFact::KIND_STATIC || $kind === CallableFact::KIND_INSTANCE
					? $this->recognizer->methodBody($target)
					: '',
			),
		]];
	}

	/**
	 * The file a call sets; a closure created of setFile() sets any file wherever it is called.
	 *
	 * @param list<string> $readSet
	 * @return array{kind: 'setFile', identity: string, path: string|null, argument: Expr|null}|null
	 */
	private function setFile(MethodCall $call, Frame $frame, PathState $state, array &$readSet): ?array
	{
		if (
			!$call->name instanceof Identifier
			|| $call->name->toLowerString() !== 'setfile'
		) {
			return null;
		}

		$receiver = $this->receiver($call->var, $frame, $state);
		if ($receiver === null || $receiver[1]) {
			return null;
		}

		$argument = $call->isPartialFunctionApplication()
			? null
			: $this->recognizer->firstArgValue($call->args);

		return [
			'kind' => 'setFile',
			'identity' => $receiver[0],
			'path' => $argument === null ? null : $this->filePath($argument, $frame, $readSet),
			'argument' => $argument,
		];
	}

	/**
	 * The calls in the expression of a method named as one of a template locator or of the datagrid taking a template.
	 *
	 * @return list<MethodCall|StaticCall>
	 */
	private function namedCalls(Expr $expr): array
	{
		$known = $this->namedCalls[spl_object_id($expr)] ?? null;
		if ($known !== null && $known[0] === $expr) {
			return $known[1];
		}

		$calls = [];
		foreach ((new NodeFinder())->find(
			[$expr],
			fn (Node $node): bool => ($node instanceof MethodCall || $node instanceof StaticCall)
				&& $node->name instanceof Identifier
				&& !$node->isPartialFunctionApplication()
				&& (
					$this->locators->locates($node->name->toString())
					|| in_array($node->name->toLowerString(), DatagridModel::METHOD_NAMES, true)
				),
		) as $call) {
			assert($call instanceof MethodCall || $call instanceof StaticCall);
			$calls[] = $call;
		}

		$this->namedCalls[spl_object_id($expr)] = [$expr, $calls];

		return $calls;
	}

	/**
	 * @param Stmt|null $stmt the statement of the expression, null for one whose value leaves it
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	private function locatedRenders(Expr $expr, ?Stmt $stmt, Frame $frame, array &$readSet): array
	{
		$locators = $this->locators;
		$effects = [];
		foreach ($this->namedCalls($expr) as $call) {
			if (!$call->name instanceof Identifier || !$locators->locates($call->name->toString())) {
				continue;
			}

			$target = $this->calledMethod($call, $frame, $readSet);
			$match = $target === null ? null : $locators->forMethod($target);
			if ($match === null) {
				continue;
			}

			[$locator, $method] = $match;
			$locatorFile = $locators->getFiles()[get_class($locator)] ?? '';

			[$answer, $fileInputs, $listings, $error] = $this->questions->ask(
				$locator,
				$method,
				$frame,
				array_values($call->getArgs()),
				$readSet,
			);

			$targets = null;
			if ($answer !== null) {
				$targets = [];
				foreach ($answer->getFiles() as $file) {
					$targets[] = [
						'kind' => strpos(
							$file,
							'*',
						) === false ? TemplatePathResolver::LITERAL : TemplatePathResolver::PATTERN,
						'path' => $file,
					];
				}
			}

			$this->located[$frame->getFile() . ':' . $call->getStartLine() . ':' . spl_object_id($call)] = [
				'file' => $frame->getFile(),
				'line' => $call->getStartLine(),
				'locator' => get_class($locator),
				'call' => $method,
				'targets' => $targets,
				'listings' => $listings,
				'error' => $error,
				'variables' => $answer === null ? $this->passedNames($call, $frame, $readSet) : [],
				'inputs' => array_values(array_filter(
					array_merge([$locatorFile], $fileInputs),
					static fn (string $file): bool => $file !== '',
				)),
			];
			if ($answer === null || $targets === []) {
				continue;
			}

			$parameters = $answer->getParametersArgument();
			$params = [];
			if ($parameters !== null) {
				$argument = $call->getArgs()[$parameters] ?? null;
				$params = $argument === null ? [] : $this->parameters($argument->value, $frame, $readSet);
			}

			$methods = [];
			foreach ($answer->getParametersCalls() as $name => $position) {
				$methods[strtolower($name)] = $position;
			}

			$later = $this->returnedObjectCalls->of($call, $stmt, $frame->getNode(), $methods);
			foreach ($later ?? [] as [$argument, $maybe]) {
				$params = self::withParameters(
					$params,
					$this->parameters($argument, $frame, $readSet),
					$maybe,
				);
			}

			if ($later === null) {
				$params = null;
			}

			$added = [];
			foreach ($answer->getAddedVariables() as $name => $type) {
				$added[] = [$name, $type, false];
			}

			if ($params !== null) {
				$params = self::withParameters($params, $added, false);
				$added = [];
			}

			$path = TemplateFiles::encode($targets);
			if (!is_string($path)) {
				continue; // @codeCoverageIgnore literal and pattern targets always encode
			}

			$identity = 'located:' . $frame->getKey() . ':' . spl_object_id($call);
			$effects[] = [
				'kind' => 'render',
				'identity' => $answer->hasFactoryDefaults() ? 'fresh:' . $identity : self::ENGINE_PREFIX . $identity,
				'hasFile' => true,
				'path' => $path,
				'params' => $params,
				'added' => $added,
				'how' => self::callOf($call),
			];
		}

		return $effects;
	}

	/**
	 * The names an array argument of a call that may be a render passes as parameters.
	 *
	 * @param MethodCall|StaticCall $call
	 * @param list<string> $readSet
	 * @return list<string>
	 */
	private function passedNames($call, Frame $frame, array &$readSet): array
	{
		$names = [];
		foreach ($call->getArgs() as $argument) {
			$value = $argument->value;
			if (!$value instanceof Array_ && !$value instanceof BinaryOp\Plus && !$value instanceof Variable) {
				continue;
			}

			foreach ($this->parameters($value, $frame, $readSet) ?? [] as [$name]) {
				$names[$name] = true;
			}
		}

		return array_keys($names);
	}

	/**
	 * @param list<array{string, Type, bool}>|null $params
	 * @param list<array{string, Type, bool}>|null $later
	 * @return list<array{string, Type, bool}>|null the parameters with the later ones replacing those of their names;
	 *         a later one that may not be passed joins the earlier one
	 */
	private static function withParameters(?array $params, ?array $later, bool $maybe): ?array
	{
		if ($params === null || $later === null) {
			return null;
		}

		$byName = [];
		foreach ($params as $param) {
			$byName[$param[0]] = $param;
		}

		foreach ($later as [$name, $type, $laterMaybe]) {
			$earlier = $byName[$name] ?? null;
			$byName[$name] = ($maybe || $laterMaybe) && $earlier !== null
				? [$name, TypeCombinator::union($earlier[1], $type), $earlier[2]]
				: [$name, $type, $maybe || $laterMaybe];
		}

		return array_values($byName);
	}

	/**
	 * @param MethodCall|StaticCall $call
	 * @param list<string> $readSet
	 */
	private function calledMethod($call, Frame $frame, array &$readSet): ?ReflectionMethod
	{
		$target = $this->calls->resolve($call, $frame->getEntryClass(), $frame->getLexicalClass());
		if ($target !== null || !$call instanceof MethodCall || !$call->name instanceof Identifier) {
			return $target;
		}

		$classNames = $this->typer->typeOf($call->var, $frame, $readSet)->getObjectClassNames();
		if (count($classNames) !== 1 || !$this->recognizer->hasClass($classNames[0])) {
			return null;
		}

		$class = $this->recognizer->classReflectionOfType(new ObjectType($classNames[0]));
		$native = $class === null ? null : $class->getNativeReflection();

		return $native !== null && $native->hasMethod($call->name->toString())
			? $native->getMethod($call->name->toString())
			: null;
	}

	/**
	 * @return list<array{file: string, line: int, locator: string, call: string, targets: list<array{kind: string, path: string}>|null, listings: list<string>, error: string|null, variables: list<string>, inputs: list<string>}>
	 */
	public function getLocated(): array
	{
		return array_values($this->located);
	}

	/**
	 * @return list<Binding>
	 */
	public function getBindings(): array
	{
		return array_values($this->bindings);
	}

	/**
	 * Records the calls handing a component library the path of a template its own templates include.
	 *
	 * @param list<string> $readSet
	 */
	private function recordBindings(Expr $expr, Stmt $stmt, Frame $frame, array &$readSet): void
	{
		$model = $this->datagrid;
		if ($model === null) {
			return;
		}

		foreach ($this->namedCalls($expr) as $call) {
			if (
				!$call instanceof MethodCall
				|| !$call->name instanceof Identifier
				|| !in_array($call->name->toLowerString(), DatagridModel::METHOD_NAMES, true)
			) {
				continue;
			}

			$key = $frame->getFile() . ':' . $call->getStartLine() . ':' . spl_object_id($call);
			$target = isset($this->bindings[$key]) ? null : $this->calledMethod($call, $frame, $readSet);
			$modelled = $target === null
				? null
				: $model->callOf($target->getDeclaringClass()->getName(), $target->getName());
			$argument = $modelled === null ? null : $call->getArgs()[$modelled['file']] ?? null;
			if (
				$modelled === null
				|| $argument === null
				|| $this->typer->typeOf($argument->value, $frame, $readSet)->isString()->no()
			) {
				continue;
			}

			$receivers = $call->var instanceof Variable && $call->var->name === 'this'
				? [$frame->getEntryClass()->getName()]
				: $this->typer->typeOf($call->var, $frame, $readSet)->getObjectClassNames();
			$reflectionProvider = $this->reflectionProvider;
			$receiverIs = static function (string $ancestor) use ($receivers, $reflectionProvider): bool {
				foreach ($receivers as $receiver) {
					if (
						!$reflectionProvider->hasClass($receiver)
						|| !$reflectionProvider->getClass($receiver)->is($ancestor)
					) {
						return false;
					}
				}

				return $receivers !== [];
			};

			$variables = [];
			if ($modelled['variables'] !== null) {
				$variablesArgument = $call->getArgs()[$modelled['variables']] ?? null;
				$variables = $variablesArgument === null
					? []
					: $this->parameters($variablesArgument->value, $frame, $readSet);
			}

			$methods = [];
			foreach ($modelled['parametersCalls'] as $name => $position) {
				$methods[strtolower($name)] = $position;
			}

			if ($methods !== []) {
				$later = $this->returnedObjectCalls->of($call, $stmt, $frame->getNode(), $methods);
				foreach ($later ?? [] as [$laterArgument, $maybe]) {
					$variables = self::withParameters(
						$variables,
						$this->parameters($laterArgument, $frame, $readSet),
						$maybe,
					);
				}

				if ($later === null) {
					$variables = null;
				}
			}

			$this->bindings[$key] = [
				'file' => $frame->getFile(),
				'line' => $call->getStartLine(),
				'call' => $modelled['key'],
				'sites' => $model->sitesOf($modelled['key'], $receiverIs),
				'receivers' => $receivers,
				'paths' => $this->questions->strings($argument->value, $frame, $readSet),
				'variables' => $variables,
			];
		}
	}

	/**
	 * @param list<string> $readSet
	 * @return list<Effect>|null
	 */
	private function tagRegistrations(Stmt $stmt, Expr $expr, Frame $frame, PathState $state, array &$readSet): ?array
	{
		$assign = $stmt instanceof Expression ? $stmt->expr : null;
		if (
			$assign instanceof Assign
			&& $assign->var instanceof ArrayDimFetch
			&& $assign->var->dim === null
			&& $assign->var->var instanceof PropertyFetch
			&& $assign->var->var->name instanceof Identifier
			&& strtolower($assign->var->var->name->toString()) === 'oncompile'
		) {
			$receiver = $this->receiver($assign->var->var->var, $frame, $state);
			if ($receiver === null || !$receiver[1]) {
				return null;
			}

			$handler = $assign->expr;
			if (!$handler instanceof Closure && !$handler instanceof ArrowFunction) {
				return [self::tagOpening($receiver[0])];
			}

			$stmts = $handler instanceof ArrowFunction ? [$handler->expr] : $handler->stmts;
			$effects = [];
			foreach ((new NodeFinder())->find(
				$stmts,
				static fn (Node $node): bool => ($node instanceof StaticCall || $node instanceof MethodCall)
					&& !$node->isPartialFunctionApplication(),
			) as $call) {
				if ($call instanceof StaticCall) {
					if (!$call->name instanceof Identifier || strtolower($call->name->toString()) !== 'install') {
						continue;
					}

					$this->installEffects($call, $receiver[0], $frame, $readSet, $effects);
				} elseif (
					$call instanceof MethodCall
					&& $call->name instanceof Identifier
					&& strtolower($call->name->toString()) === 'addmacro'
				) {
					$effects[] = $this->macroEffect($call, $receiver[0], $frame);
				}
			}

			return $effects;
		}

		if ($expr instanceof Expr\CallLike && $expr->isPartialFunctionApplication()) {
			return null;
		}

		if ($stmt instanceof Expression && $expr instanceof StaticCall && $expr === $stmt->expr) {
			if (!$expr->name instanceof Identifier || strtolower($expr->name->toString()) !== 'install') {
				return null;
			}

			$compiler = TemplateRecognizer::argValue($expr->args, 0, 'compiler');
			if (
				!$compiler instanceof MethodCall
				|| !$compiler->name instanceof Identifier
				|| strtolower($compiler->name->toString()) !== 'getcompiler'
			) {
				return null;
			}

			$receiver = $this->receiver($compiler->var, $frame, $state);
			if ($receiver === null || !$receiver[1]) {
				return null;
			}

			$effects = [];
			$this->installEffects($expr, $receiver[0], $frame, $readSet, $effects);

			return $effects;
		}

		if (
			!$stmt instanceof Expression
			|| !$expr instanceof MethodCall
			|| $expr !== $stmt->expr
			|| !$expr->name instanceof Identifier
		) {
			return null;
		}

		$method = strtolower($expr->name->toString());
		if ($method !== 'addmacro' && $method !== 'addextension' && $method !== 'addprovider') {
			return null;
		}

		$target = $expr->var;
		if (
			$method === 'addmacro'
			&& $target instanceof MethodCall
			&& $target->name instanceof Identifier
			&& strtolower($target->name->toString()) === 'getcompiler'
		) {
			$target = $target->var;
		}

		$receiver = $this->receiver($target, $frame, $state);
		if ($receiver === null || !$receiver[1]) {
			return null;
		}

		if ($method === 'addmacro') {
			return [$this->macroEffect($expr, $receiver[0], $frame)];
		}

		if ($method === 'addprovider') {
			$name = TemplateRecognizer::argValue($expr->args, 0, 'name');

			return [$name instanceof String_
				? self::tagEffect($receiver[0], self::PROVIDER_PREFIX . $name->value, '', $frame, $expr)
				: self::tagOpening($receiver[0])];
		}

		return $this->extensionEffects($expr, $receiver[0], $frame, $readSet);
	}

	/**
	 * @return array{kind: 'open', identity: string, type: TemplateRegistry::TAG, reason: CallableFact::OPEN_*}
	 */
	private static function tagOpening(string $identity): array
	{
		return [
			'kind' => 'open',
			'identity' => $identity,
			'type' => TemplateRegistry::TAG,
			'reason' => CallableFact::OPEN_UNREADABLE,
		];
	}

	/**
	 * @return array{kind: 'callable', identity: string, type: TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG, name: string, fact: CallableFact}|array{kind: 'open', identity: string, type: TemplateRegistry::TAG, reason: CallableFact::OPEN_*}
	 */
	private function macroEffect(MethodCall $call, string $identity, Frame $frame): array
	{
		$name = TemplateRecognizer::argValue($call->args, 0, 'name');
		if (!$name instanceof String_) {
			return self::tagOpening($identity);
		}

		return self::tagEffect($identity, $name->value, '', $frame, $call);
	}

	/**
	 * @return array{kind: 'callable', identity: string, type: TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG, name: string, fact: CallableFact}
	 */
	private static function tagEffect(string $identity, string $name, string $target, Frame $frame, Node $site): array
	{
		return [
			'kind' => 'callable',
			'identity' => $identity,
			'type' => TemplateRegistry::TAG,
			'name' => $name,
			'fact' => new CallableFact(
				$name,
				CallableFact::KIND_UNTYPED,
				$target,
				false,
				Certainty::HAPPENS,
				[['file' => $frame->getFile(), 'line' => $site->getStartLine()]],
			),
		];
	}

	/**
	 * @param list<string> $readSet
	 * @param list<Effect> $effects
	 */
	private function installEffects(
		StaticCall $call,
		string $identity,
		Frame $frame,
		array &$readSet,
		array &$effects
	): void
	{
		if (!$call->class instanceof Name) {
			$effects[] = self::tagOpening($identity);

			return;
		}

		$className = $call->class->toString();
		$names = $this->installedMacros($className, $readSet, 0);
		if ($names === null) {
			$effects[] = self::tagOpening($identity);

			return;
		}

		foreach ($names as $name) {
			$effects[] = self::tagEffect($identity, $name, $className, $frame, $call);
		}
	}

	/**
	 * @param list<string> $readSet
	 * @return list<string>|null
	 */
	private function installedMacros(string $className, array &$readSet, int $depth): ?array
	{
		$method = $this->methodNode($className, 'install', $readSet);
		if ($method === null || $depth > 4) {
			return null;
		}

		$names = [];
		foreach ((new NodeFinder())->find(
			$method[0]->stmts ?? [],
			static fn (Node $node): bool => $node instanceof MethodCall || $node instanceof StaticCall,
		) as $call) {
			if (
				(!$call instanceof MethodCall && !$call instanceof StaticCall)
				|| !$call->name instanceof Identifier
				|| $call->isPartialFunctionApplication()
			) {
				continue;
			}

			$called = strtolower($call->name->toString());
			if ($call instanceof MethodCall && $called === 'addmacro') {
				$name = TemplateRecognizer::argValue($call->args, 0, 'name');
				if (!$name instanceof String_) {
					return null;
				}

				$names[] = $name->value;
			} elseif ($call instanceof StaticCall && $called === 'install') {
				if (
					!$call->class instanceof Name
					|| strtolower(
						$call->class->toString(),
					) !== 'parent'
					|| $method[1] === null
				) {
					return null;
				}

				$inherited = $this->installedMacros($method[1], $readSet, $depth + 1);
				if ($inherited === null) {
					return null;
				}

				foreach ($inherited as $name) {
					$names[] = $name;
				}
			}
		}

		return $names;
	}

	/**
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	private function extensionEffects(MethodCall $call, string $identity, Frame $frame, array &$readSet): array
	{
		$extension = TemplateRecognizer::argValue($call->args, 0, 'extension');
		$opened = [
			self::tagOpening($identity),
			['kind' => 'open', 'identity' => $identity, 'type' => TemplateRegistry::FILTER, 'reason' => CallableFact::OPEN_UNREADABLE],
			['kind' => 'open', 'identity' => $identity, 'type' => TemplateRegistry::FUNCTION, 'reason' => CallableFact::OPEN_UNREADABLE],
		];
		if (!$extension instanceof New_ || !$extension->class instanceof Name) {
			return $opened;
		}

		$className = $extension->class->toString();
		$effects = [];
		foreach ([
			['getTags', TemplateRegistry::TAG, ''],
			['getProviders', TemplateRegistry::TAG, self::PROVIDER_PREFIX],
			['getFilters', TemplateRegistry::FILTER, ''],
			['getFunctions', TemplateRegistry::FUNCTION, ''],
		] as [$getter, $type, $prefix]) {
			$names = $this->declaredNames($className, $getter, $readSet);
			if ($names === null) {
				foreach ($opened as $opening) {
					if ($opening['type'] === $type) {
						$effects[] = $opening;
					}
				}

				continue;
			}

			foreach ($names as $name) {
				$effect = self::tagEffect(
					$identity,
					$prefix . self::bareName($getter, $name),
					$className,
					$frame,
					$call,
				);
				$effect['type'] = $type;
				$effects[] = $effect;
			}
		}

		return $effects;
	}

	private static function bareName(string $getter, string $name): string
	{
		return $getter === 'getTags' && strncmp($name, 'n:', 2) === 0 ? substr($name, 2) : $name;
	}

	/**
	 * @param list<string> $readSet
	 * @return list<string>|null
	 */
	private function declaredNames(string $className, string $getter, array &$readSet): ?array
	{
		if (!$this->recognizer->hasClass($className)) {
			return null;
		}

		$native = $this->reflectionProvider->getClass($className)->getNativeReflection();
		if (!$native->hasMethod($getter)) {
			return null;
		}

		$declaring = $native->getMethod($getter)->getDeclaringClass()->getName();
		if (strncmp($declaring, 'Latte\\', 6) === 0) {
			return [];
		}

		$method = $this->methodNode($className, $getter, $readSet);
		if ($method === null) {
			return null;
		}

		$names = [];
		foreach ((new NodeFinder())->findInstanceOf($method[0]->stmts ?? [], Return_::class) as $return) {
			if (!$return->expr instanceof Array_) {
				return null;
			}

			foreach ($return->expr->items as $item) {
				if ($item->unpack || !$item->key instanceof String_) {
					return null;
				}

				$names[] = $item->key->value;
			}
		}

		return $names;
	}

	/**
	 * @param list<string> $readSet
	 * @return array{ClassMethod, string|null}|null
	 */
	private function methodNode(string $className, string $methodName, array &$readSet): ?array
	{
		if (!$this->recognizer->hasClass($className)) {
			return null;
		}

		$class = $this->recognizer->classReflectionOfType(new ObjectType($className));
		if ($class === null || !$class->getNativeReflection()->hasMethod($methodName)) {
			return null;
		}

		$method = $class->getNativeReflection()->getMethod($methodName);
		$file = $method->getFileName();
		$startLine = $method->getStartLine();
		if ($file === false || $startLine === false) {
			return null;
		}

		$node = $this->summaries->methodNode(
			$file,
			$startLine,
			CallResolver::bodyName($method),
			$method->getDeclaringClass()->getName(),
		);
		if ($node === null) {
			return null;
		}

		$readSet[] = $file;
		$parent = $method->getDeclaringClass()->getParentClass();

		return [$node, $parent === false ? null : $parent->getName()];
	}

	/**
	 * `$template->x = …` (and `??=`, a compound assignment, a write into an element of x), `$template->$name = …` opening
	 * the variable set.
	 *
	 * @param Assign|AssignOp $assign
	 * @param list<string> $readSet
	 * @return array{kind: 'open', identity: string, type: TemplateRegistry::VARIABLE, reason: CallableFact::OPEN_*}|array{kind: 'assign', identity: string, name: string, type: Type, part: bool, how: string|null}|null
	 */
	private function assignment(Expr $assign, Frame $frame, PathState $state, array &$readSet): ?array
	{
		$target = $assign->var;
		$part = false;
		while ($target instanceof ArrayDimFetch) {
			$target = $target->var;
			$part = true;
		}

		if (!$target instanceof PropertyFetch) {
			return null;
		}

		$receiver = $this->receiver($target->var, $frame, $state);
		if ($receiver === null || $receiver[1]) {
			return null;
		}

		if (!$target->name instanceof Identifier) {
			return [
				'kind' => 'open',
				'identity' => $receiver[0],
				'type' => TemplateRegistry::VARIABLE,
				'reason' => CallableFact::OPEN_DYNAMIC_NAME,
			];
		}

		if ($part) {
			$type = new ArrayType(new MixedType(), new MixedType());
		} elseif ($assign instanceof Assign) {
			$type = $this->valueTyper->typeOf($assign->expr, $frame, $readSet);
		} elseif ($assign instanceof Coalesce) {
			$type = $this->valueTyper->typeOf($assign->expr, $frame, $readSet);
			$part = true;
		} else {
			$type = new MixedType();
		}

		return [
			'kind' => 'assign',
			'identity' => $receiver[0],
			'name' => $target->name->toString(),
			'type' => $type,
			'part' => $part,
			'how' => $assign->var instanceof ArrayDimFetch
				? null
				: self::codeOf(
					$assign->var,
				) . ' ' . ($assign instanceof Coalesce ? '??=' : '=') . ' …',
		];
	}

	/**
	 * setParameters([...]) and add('x', …) assign each named variable; an array or a name the trace cannot read opens the
	 * variable set.
	 *
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	private function parameterEffects(
		string $method,
		MethodCall $call,
		string $identity,
		Frame $frame,
		array &$readSet
	): array
	{
		if ($method === 'add') {
			$name = TemplateRecognizer::argValue($call->args, 0, 'name');
			$value = TemplateRecognizer::argValue($call->args, 1, 'value');
			if (!$name instanceof String_ || $value === null) {
				return [[
					'kind' => 'open',
					'identity' => $identity,
					'type' => TemplateRegistry::VARIABLE,
					'reason' => CallableFact::OPEN_DYNAMIC_NAME,
				]];
			}

			return [[
				'kind' => 'assign',
				'identity' => $identity,
				'name' => $name->value,
				'type' => $this->valueTyper->typeOf($value, $frame, $readSet),
				'part' => false,
				'how' => self::codeOf($call->var) . "->add('%s', …)",
			]];
		}

		$params = $this->parameters(TemplateRecognizer::argValue($call->args, 0, 'params'), $frame, $readSet);
		if ($params === null) {
			return [[
				'kind' => 'open',
				'identity' => $identity,
				'type' => TemplateRegistry::VARIABLE,
				'reason' => CallableFact::OPEN_PARAMETERS,
			]];
		}

		$effects = [];
		foreach ($params as [$name, $type, $maybe]) {
			$effects[] = [
				'kind' => 'assign',
				'identity' => $identity,
				'name' => $name,
				'type' => $type,
				'part' => false,
				'maybe' => $maybe,
				'how' => self::codeOf($call->var) . "->setParameters(['%s' => …])",
			];
		}

		return $effects;
	}

	/**
	 * @param list<string> $readSet
	 * @return list<array{string, Type, bool}>|null
	 */
	private function parameters(?Expr $array, Frame $frame, array &$readSet, int $depth = 0): ?array
	{
		if ($array instanceof Array_) {
			$params = [];
			foreach ($array->items as $item) {
				if ($item->unpack || !$item->key instanceof String_) {
					return null;
				}

				$params[] = [$item->key->value, $this->valueTyper->typeOf($item->value, $frame, $readSet), false];
			}

			return $params;
		}

		if ($array instanceof BinaryOp\Plus && $depth < 4) {
			$left = $this->parameters($array->left, $frame, $readSet, $depth + 1);
			$right = $this->parameters($array->right, $frame, $readSet, $depth + 1);
			if ($left === null || $right === null) {
				return null;
			}

			$names = [];
			foreach ($left as [$name]) {
				$names[$name] = true;
			}

			foreach ($right as $param) {
				if (!isset($names[$param[0]])) {
					$left[] = $param;
				}
			}

			return $left;
		}

		if ($array instanceof Variable && is_string($array->name) && $depth < 4) {
			return $this->arrayVariable($array->name, $frame, $readSet, $depth);
		}

		if (($array instanceof MethodCall || $array instanceof StaticCall) && $depth < 4) {
			$returned = $this->returnedParameters($array, $frame, $readSet, $depth);
			if ($returned !== null) {
				return $returned;
			}
		}

		return $array === null ? null : $this->objectParameters($array, $frame, $readSet);
	}

	/**
	 * The parameters of a local the method builds an array in: a literal, `+` of literals or the argument passed for the
	 * parameter of that name, then element writes, each maybe unless a statement of the method's own body writes it.
	 *
	 * @param list<string> $readSet
	 * @return list<array{string, Type, bool}>|null null where anything else binds the local, opening the set
	 */
	private function arrayVariable(string $name, Frame $frame, array &$readSet, int $depth): ?array
	{
		$node = $frame->getNode();
		$stmts = $node instanceof ArrowFunction ? [] : ($node->stmts ?? []);
		if ($this->passedByReference($name, $stmts, $frame, $readSet)) {
			return null;
		}

		$topLevel = [];
		foreach ($stmts as $stmt) {
			if ($stmt instanceof Expression) {
				$topLevel[spl_object_id($stmt->expr)] = true;
			}
		}

		$initial = null;
		$writes = [];
		foreach (BodyNodes::find(
			$stmts,
			static fn (Node $candidate): bool => $candidate instanceof Expr,
		) as $expr) {
			if (!$expr instanceof Assign && !$expr instanceof AssignOp && !$expr instanceof Expr\AssignRef) {
				continue;
			}

			$target = $expr->var;
			if ($target instanceof Variable && $target->name === $name) {
				if (!$expr instanceof Assign || $initial !== null) {
					return null;
				}

				$initial = $expr->expr;

				continue;
			}

			if (
				$target instanceof ArrayDimFetch
				&& $target->var instanceof Variable
				&& $target->var->name === $name
			) {
				if (!$expr instanceof Assign || !$target->dim instanceof String_) {
					return null;
				}

				$writes[] = [$target->dim->value, $expr->expr, !isset($topLevel[spl_object_id($expr)])];
			}
		}

		$initialFrame = $frame;
		if ($initial === null) {
			$bound = $frame->getNode() instanceof ClassMethod || $frame->getNode() instanceof Function_
				? $frame->boundParameter($name)
				: null;
			if ($bound === null) {
				return null;
			}

			[$initial, $initialFrame] = $bound;
		}

		$params = $this->parameters($initial, $initialFrame, $readSet, $depth + 1);
		if ($params === null) {
			return null;
		}

		foreach ($writes as $write) {
			$params[] = [$write[0], $this->valueTyper->typeOf($write[1], $frame, $readSet), $write[2]];
		}

		return $params;
	}

	/**
	 * Whether a local is handed to a by-reference parameter, so the callee may change it in any way.
	 *
	 * @param array<Node> $stmts
	 * @param list<string> $readSet
	 */
	private function passedByReference(string $name, array $stmts, Frame $frame, array &$readSet): bool
	{
		foreach (BodyNodes::find($stmts, static fn (Node $node): bool => $node instanceof Expr\CallLike) as $call) {
			if (!$call instanceof Expr\CallLike || $call->isPartialFunctionApplication()) {
				continue;
			}

			foreach ($call->getArgs() as $position => $arg) {
				if (!$arg->value instanceof Variable || $arg->value->name !== $name) {
					continue;
				}

				$parameters = $this->calledParameters($call, $frame, $readSet);
				if ($parameters === null) {
					continue;
				}

				$parameter = $arg->name !== null
					? ($parameters[$arg->name->toString()] ?? null)
					: (array_values($parameters)[$position] ?? null);
				if ($parameter === null && $parameters !== []) {
					$last = array_values($parameters)[count($parameters) - 1];
					$parameter = $last[1] ? $last : null;
				}

				if ($parameter !== null && $parameter[0]) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param list<string> $readSet
	 * @return array<string, array{bool, bool}>|null by name: passed by reference, variadic
	 */
	private function calledParameters(Expr\CallLike $call, Frame $frame, array &$readSet): ?array
	{
		$parameters = null;
		if ($call instanceof Expr\FuncCall && $call->name instanceof Name) {
			foreach ([$call->name->getAttribute('namespacedName'), $call->name] as $candidate) {
				if (!$candidate instanceof Name) {
					continue;
				}

				$fqn = new Name\FullyQualified($candidate->toString());
				if ($this->reflectionProvider->hasFunction($fqn, null)) {
					$parameters = $this->reflectionProvider->getFunction($fqn, null)->getVariants()[0]->getParameters();

					break;
				}
			}
		} elseif (($call instanceof MethodCall || $call instanceof StaticCall) && $call->name instanceof Identifier) {
			$method = $this->calledMethod($call, $frame, $readSet);
			$parameters = $method === null ? null : $method->getParameters();
		}

		if ($parameters === null) {
			return null;
		}

		$byName = [];
		foreach ($parameters as $parameter) {
			$byName[$parameter->getName()] = $parameter instanceof ReflectionParameter ? [$parameter->isPassedByReference(), $parameter->isVariadic()] : [
				$parameter->passedByReference()->yes(),
				$parameter->isVariadic(),
			];
		}

		return $byName;
	}

	/**
	 * The parameters a method of the traced object builds in the array it returns; a key some return lacks is maybe.
	 *
	 * @param MethodCall|StaticCall $call
	 * @param list<string> $readSet
	 * @return list<array{string, Type, bool}>|null
	 */
	private function returnedParameters($call, Frame $frame, array &$readSet, int $depth): ?array
	{
		$target = $this->calls->resolve($call, $frame->getEntryClass(), $frame->getLexicalClass());
		if ($target === null) {
			return null;
		}

		$file = $target->getFileName();
		$startLine = $target->getStartLine();
		if ($file === false || $startLine === false) {
			return null;
		}

		$method = $this->summaries->methodNode(
			$file,
			$startLine,
			CallResolver::bodyName($target),
			$target->getDeclaringClass()->getName(),
		);
		if ($method === null || $method->stmts === null) {
			return null;
		}

		$declaring = $target->getDeclaringClass()->getName();
		$lexical = $this->recognizer->hasClass($declaring)
			? $this->recognizer->classReflectionOfType(new ObjectType($declaring))
			: null;
		$callee = new Frame(
			$frame->getEntryClass(),
			$lexical ?? $frame->getLexicalClass(),
			$target->getName(),
			$file,
			Frame::bodyKey($file, $method),
			$method,
		);
		$readSet[] = $file;

		$byReturn = [];
		foreach ((new NodeFinder())->findInstanceOf($method->stmts, Return_::class) as $return) {
			$params = $return->expr === null ? null : $this->parameters($return->expr, $callee, $readSet, $depth + 1);
			if ($params === null) {
				return null;
			}

			$byReturn[] = $params;
		}

		if ($byReturn === []) {
			return null;
		}

		$merged = [];
		foreach ($byReturn as $params) {
			foreach ($params as [$name, $type, $maybe]) {
				$merged[$name] = isset($merged[$name])
					? [$name, TypeCombinator::union($merged[$name][1], $type), $merged[$name][2] || $maybe]
					: [$name, $type, $maybe];
			}
		}

		foreach ($merged as $name => $param) {
			foreach ($byReturn as $params) {
				$present = false;
				foreach ($params as [$paramName]) {
					$present = $present || $paramName === $name;
				}

				if (!$present) {
					$merged[$name][2] = true;
				}
			}
		}

		return array_values($merged);
	}

	/**
	 * The parameters of an object of a class with public properties, as Latte reads them.
	 *
	 * @param list<string> $readSet
	 * @return list<array{string, Type, bool}>|null
	 */
	private function objectParameters(Expr $expr, Frame $frame, array &$readSet): ?array
	{
		$classNames = $this->typer->typeOf($expr, $frame, $readSet)->getObjectClassNames();
		if (count($classNames) !== 1 || !$this->recognizer->hasClass($classNames[0])) {
			return null;
		}

		$class = $this->recognizer->classReflectionOfType(new ObjectType($classNames[0]));
		if ($class === null) {
			return null;
		}

		$params = [];
		foreach ($class->getNativeReflection()->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
			if ($property->isStatic()) {
				continue;
			}

			$params[] = [
				$property->getName(),
				$class->getNativeProperty($property->getName())->getReadableType(),
				false,
			];
		}

		$file = $class->getFileName();
		if ($file !== null) {
			$readSet[] = $file;
		}

		return $params;
	}

	/**
	 * @param list<string> $readSet
	 * @return array{kind: 'render', identity: string, hasFile: bool, path: string|null, params: list<array{string, Type, bool}>|null, added?: list<array{string, Type, bool}>, argument?: Expr|null, how?: string}|null
	 */
	private function render(Expr $expr, Frame $frame, PathState $state, array &$readSet): ?array
	{
		if ($expr instanceof Expr\Cast\String_) {
			return $this->stringRender($expr->expr, $frame, $state);
		}

		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->isPartialFunctionApplication()
			|| !in_array(strtolower($expr->name->toString()), self::RENDER_METHODS, true)
		) {
			return null;
		}

		$receiver = $this->receiver($expr->var, $frame, $state);
		if ($receiver === null || ($receiver[1] && !self::isEngine($receiver[0]))) {
			return null;
		}

		$argument = TemplateRecognizer::argValue($expr->args, 0, $receiver[1] ? 'name' : 'file');
		if ($argument instanceof ConstFetch && strtolower($argument->name->toString()) === 'null') {
			$argument = null;
		}

		$params = TemplateRecognizer::argValue($expr->args, 1, 'params');

		return [
			'kind' => 'render',
			'identity' => $receiver[0],
			'hasFile' => $argument !== null,
			'path' => $argument === null ? null : $this->filePath($argument, $frame, $readSet),
			'params' => $params === null ? [] : $this->parameters($params, $frame, $readSet),
			'argument' => $argument,
			'how' => self::callOf($expr),
		];
	}

	/**
	 * A call as written, with one of the parameters it passes.
	 *
	 * @param MethodCall|StaticCall $call
	 */
	private static function callOf($call): string
	{
		return ($call instanceof MethodCall
			? self::codeOf($call->var) . '->'
			: self::codeOf($call->class) . '::')
			. ($call->name instanceof Identifier ? $call->name->toString() : '…') . "(…, ['%s' => …])";
	}

	/**
	 * The code of an object or a class for a text formatted later.
	 */
	private static function codeOf(Node $node): string
	{
		$code = self::shortCodeOf($node);
		if ($code === null) {
			$printer = new Standard();
			$code = (string) preg_replace(
				'~\s+~',
				' ',
				$node instanceof Expr ? $printer->prettyPrintExpr($node) : $printer->prettyPrint([$node]),
			);
		}

		return str_replace('%', '%%', (string) preg_replace('~^(.{' . self::MAX_CODE . '}).+~u', '$1...', $code));
	}

	/**
	 * The code of a variable or of a property or an argumentless call on one, null for another.
	 */
	private static function shortCodeOf(Node $node): ?string
	{
		if ($node instanceof Variable) {
			return is_string($node->name) ? '$' . $node->name : null;
		}

		if (
			(!$node instanceof PropertyFetch && (!$node instanceof MethodCall || $node->args !== []))
			|| !$node->name instanceof Identifier
		) {
			return null;
		}

		$object = self::shortCodeOf($node->var);

		return $object === null
			? null
			: $object . '->' . $node->name->toString() . ($node instanceof MethodCall ? '()' : '');
	}

	/**
	 * A template object turned into a string renders it (Template::__toString()).
	 *
	 * @return array{kind: 'render', identity: string, hasFile: bool, path: string|null, params: list<array{string, Type, bool}>|null}|null
	 */
	private function stringRender(Expr $expr, Frame $frame, PathState $state): ?array
	{
		$receiver = $this->receiver($expr, $frame, $state);
		if ($receiver === null || $receiver[1]) {
			return null;
		}

		return ['kind' => 'render', 'identity' => $receiver[0], 'hasFile' => false, 'path' => null, 'params' => []];
	}

	/**
	 * The renders of a call ending the request, whose statement then runs no further: the template a presenter sends,
	 * which renders when sent, and a template rendered in its arguments (`sendJson(['html' => (string) $template])`).
	 *
	 * @param MethodCall|Expr\NullsafeMethodCall|StaticCall $call
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	public function boundaryRenders(
		ReflectionMethod $target,
		$call,
		Frame $frame,
		PathState $state,
		array &$readSet
	): array
	{
		if ($call->isPartialFunctionApplication()) {
			return [];
		}

		$effects = [];
		$argument = $call->getArgs()[0]->value ?? null;
		if ($target->getDeclaringClass()->getName() === UiPresenter::class && $argument !== null) {
			$method = strtolower($target->getName());
			$sent = null;
			if ($method === 'sendtemplate') {
				$sent = $argument;
			} elseif ($method === 'sendresponse' && $argument instanceof New_ && $this->isTextResponse($argument)) {
				$sent = $argument->isPartialFunctionApplication() ? null : ($argument->getArgs()[0]->value ?? null);
			}

			$render = $sent === null ? null : $this->stringRender($sent, $frame, $state);
			if ($render !== null) {
				$effects[] = $render;
			}
		}

		foreach ($call->getArgs() as $arg) {
			foreach ((new NodeFinder())->find(
				[$arg->value],
				static fn (Node $node): bool => $node instanceof Expr\Cast\String_ || $node instanceof MethodCall,
			) as $nested) {
				$render = $nested instanceof Expr ? $this->render($nested, $frame, $state, $readSet) : null;
				if ($render !== null) {
					$effects[] = $render;
				}
			}
		}

		return $effects;
	}

	private function isTextResponse(New_ $new): bool
	{
		return $new->class instanceof Name && ltrim($new->class->toString(), '\\') === TextResponse::class;
	}

	/**
	 * Whether a text response a presenter sends at once through Nette's sendResponse() is the send of the template it
	 * is given, not a store of it; an override of sendResponse() runs first, so the response is followed into it.
	 */
	private function sentAtOnce(New_ $new, Frame $frame, PathState $state): bool
	{
		if (!$this->isTextResponse($new)) {
			return false;
		}

		$node = $frame->getNode();
		$stmts = $node instanceof ArrowFunction ? [$node->expr] : ($node->stmts ?? []);
		foreach (BodyNodes::find(
			$stmts,
			static fn (Node $candidate): bool => $candidate instanceof MethodCall
				&& $candidate->name instanceof Identifier
				&& strtolower($candidate->name->toString()) === 'sendresponse',
		) as $call) {
			if (
				$call instanceof MethodCall
				&& !$call->isPartialFunctionApplication()
				&& ($call->getArgs()[0]->value ?? null) === $new
				&& $this->isRenderer($call->var, $frame, $state)
			) {
				$sent = $this->calls->resolve($call, $frame->getEntryClass(), $frame->getLexicalClass());

				return $sent === null || $sent->getDeclaringClass()->getName() === UiPresenter::class;
			}
		}

		return false;
	}

	/**
	 * The file argument as one value: a literal path or the encoded alternatives.
	 *
	 * @param list<string> $readSet
	 * @return string|null null when nothing names it
	 */
	private function filePath(Expr $argument, Frame $frame, array &$readSet): ?string
	{
		$file = TemplateFiles::encode($this->paths->alternatives($argument, $frame, $readSet));

		return $file === TemplateRegistry::FILE_OPAQUE ? null : $file;
	}

	/**
	 * What the file argument of a setFile() or a render names: a literal path, a path the renderer's own method
	 * returns, or neither.
	 *
	 * @return array{kind: SetFileFact::KIND_*, path: string|null, conventionMethod: string|null}
	 */
	public function fileTarget(?Expr $argument, string $file): array
	{
		return $this->recognizer->classifySetFileArg($argument, $file);
	}

	/**
	 * Whether the identity is an engine of its own (created in place, held in a property or a local), not a template's.
	 */
	public static function isEngine(string $identity): bool
	{
		return strncmp($identity, self::ENGINE_PREFIX, strlen(self::ENGINE_PREFIX)) === 0;
	}

	/**
	 * A template object stored into the renderer's own template property is the renderer's template from there on, with
	 * its registrations and file; an object the trace does not follow replaces it with one it knows nothing of.
	 *
	 * @return array{kind: 'adopt', identity: string, from: list<string>}|null
	 */
	private function adopted(Assign $assign, Frame $frame, PathState $state): ?array
	{
		if (
			!$assign->var instanceof PropertyFetch
			|| $this->originIdentity($assign->var, $frame, $state, null) !== TemplateTraceState::OWN
		) {
			return null;
		}

		$from = [];
		$own = false;
		foreach (self::identities(Values::of($assign->expr, $frame, $state, $this->hooks())) as [$identity, $engine]) {
			if ($identity === TemplateTraceState::OWN) {
				$own = true;
			} elseif (!$engine) {
				$from[] = $identity;
			}
		}

		return $own && $from === [] ? null : ['kind' => 'adopt', 'identity' => TemplateTraceState::OWN, 'from' => $from];
	}

	/**
	 * @return array{kind: 'init', identity: string, fromCreate: bool, creation: Creation|null}|null
	 */
	private function init(Assign $assign, Frame $frame, PathState $state): ?array
	{
		if (!$assign->var instanceof Variable || !is_string($assign->var->name)) {
			return null;
		}

		$local = self::ENGINE_PREFIX . self::local($frame, $assign->var->name);
		if (isset($this->value($assign->expr, $frame, $state, $assign->var->name)[$local])) {
			return ['kind' => 'init', 'identity' => $local, 'fromCreate' => false, 'creation' => null];
		}

		if (self::isCreateTemplateFrame($frame)) {
			return null;
		}

		if ($assign->expr instanceof New_ && $this->newTemplateClass($assign->expr, $frame) !== null) {
			return [
				'kind' => 'init',
				'identity' => self::local($frame, $assign->var->name),
				'fromCreate' => false,
				'creation' => $this->creation($assign->expr, $frame),
			];
		}

		$created = $this->createdBy($assign->expr, $frame);
		if ($created === null) {
			return null;
		}

		$identity = self::local($frame, $assign->var->name);
		if (!$created['attributed']) {
			$this->unattributed[$identity] = $frame->label();
		}

		$receiver = $created['receiver'];

		return [
			'kind' => 'init',
			'identity' => $identity,
			'fromCreate' => $created['attributed'] && ($receiver === null || !$receiver->is(UiTemplateFactory::class)),
			'creation' => $this->creation($assign->expr, $frame),
		];
	}

	/**
	 * A call creating a template object: a trusted createTemplate(), or one on a receiver the frame types whose
	 * createTemplate() returns a template.
	 *
	 * @return array{receiver: ClassReflection|null, attributed: bool}|null not attributed for a receiver nothing types,
	 *   or one whose method declares no template and has no body (an interface's)
	 */
	private function createdBy(Expr $expr, Frame $frame): ?array
	{
		if (
			(!$expr instanceof MethodCall && !$expr instanceof Expr\NullsafeMethodCall && !$expr instanceof StaticCall)
			|| !$expr->name instanceof Identifier
			|| $expr->isPartialFunctionApplication()
		) {
			return null;
		}

		$key = spl_object_id($expr) . "\0" . $frame->getKey() . "\0" . $frame->getEntryClass()->getName() . "\0"
			. $frame->getLexicalClass()->getName();
		if (!array_key_exists($key, $this->creators)) {
			$this->creators[$key] = $this->creator($expr, $frame);
		}

		return $this->creators[$key];
	}

	/**
	 * @param MethodCall|Expr\NullsafeMethodCall|StaticCall $call
	 * @return array{receiver: ClassReflection|null, attributed: bool}|null
	 */
	private function creator(Expr $call, Frame $frame): ?array
	{
		$entry = $frame->getEntryClass();
		$lexical = $frame->getLexicalClass();
		assert($call->name instanceof Identifier);
		$name = $call->name->toString();
		if (
			!$call instanceof Expr\NullsafeMethodCall
			&& $this->recognizer->isTrustedCreateTemplateCall($call, $entry, $lexical)
		) {
			return [
				'receiver' => $call instanceof MethodCall
					? $this->recognizer->classOfReceiverExpr($call->var, $entry, $lexical)
					: $this->recognizer->staticCallReceiverClass($call, $entry, $lexical),
				'attributed' => true,
			];
		}

		if (strtolower($name) !== strtolower(TemplateRecognizer::CREATE_TEMPLATE_METHOD)) {
			return null;
		}

		$receiver = $call instanceof StaticCall
			? $this->recognizer->staticCallReceiverClass($call, $entry, $lexical)
			: $this->receiverClass($call->var, $frame, $this->typedFiles);
		if ($receiver === null) {
			return ['receiver' => null, 'attributed' => false];
		}

		$native = $receiver->getNativeReflection();
		if (!$native->hasMethod($name)) {
			return null;
		}

		$returned = $this->recognizer->methodReturnType($receiver, $name);
		if ($this->recognizer->isTemplateIshType($returned)) {
			return ['receiver' => $receiver, 'attributed' => true];
		}

		if (
			($returned !== null && (new ObjectType(UiTemplate::class))->isSuperTypeOf($returned)->no())
			|| !$native->getMethod($name)->isAbstract()
		) {
			return null;
		}

		return ['receiver' => $receiver, 'attributed' => false];
	}

	/**
	 * A local the trace holds no object in that is typed as a template: a template object it cannot attribute, open; a
	 * parameter a call binds holds what the caller's argument holds, the same object down the calls.
	 */
	private function heldTemplate(Expr $expr, Frame $frame): ?string
	{
		if (!$expr instanceof Variable || !is_string($expr->name) || $expr->name === 'this') {
			return null;
		}

		$bound = $frame->getCaller() === null ? null : $frame->boundParameter($expr->name);
		$passed = $bound === null ? null : $this->heldTemplate($bound[0], $bound[1]);
		if ($passed !== null || $frame->isForeign()) {
			return $passed;
		}

		$identity = self::HELD_PREFIX . self::local($frame, $expr->name);
		if (!array_key_exists($identity, $this->held)) {
			$type = TypeCombinator::removeNull($this->typer->typeOf($expr, $frame, $this->typedFiles));
			$this->typer->readAncestry($type, $this->typedFiles);
			$this->held[$identity] = $type->getObjectClassNames() !== []
				&& (new ObjectType(UiTemplate::class))->isSuperTypeOf($type)->yes();
		}

		if (!$this->held[$identity]) {
			return null;
		}

		$this->unattributed[$identity] = $frame->label();
		$node = $frame->getNode();
		if (
			$frame->getCaller() === null
			&& $node instanceof ClassMethod
			&& self::isUnwrittenParameter($node, $expr->name)
		) {
			$this->parameters[$identity] = [$frame->getLexicalClass()->getName(), $node->name->toString(), $expr->name];
		}

		return $identity;
	}

	private static function isParameter(Expr $expr, Frame $frame): bool
	{
		if (!$expr instanceof Variable || !is_string($expr->name)) {
			return false;
		}

		foreach ($frame->getNode()->params as $param) {
			if ($param->var instanceof Variable && $param->var->name === $expr->name) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the method takes the parameter by value, one at a time, and never writes it: it holds what each call passes.
	 */
	private static function isUnwrittenParameter(ClassMethod $method, string $name): bool
	{
		$declared = false;
		foreach ($method->params as $param) {
			if ($param->var instanceof Variable && $param->var->name === $name) {
				if ($param->byRef || $param->variadic) {
					return false;
				}

				$declared = true;
			}
		}

		return $declared && (new NodeFinder())->findFirst(
			$method->stmts ?? [],
			static fn (Node $node): bool => (
				($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp)
					&& self::writes($node->var, $name)
			)
				|| ($node instanceof AssignRef && self::writes($node->expr, $name))
				|| ($node instanceof Foreach_
					&& (
						self::writes($node->valueVar, $name)
						|| ($node->keyVar !== null && self::writes($node->keyVar, $name))
					))
				|| (($node instanceof Unset_ || $node instanceof Global_) && self::writesAny($node->vars, $name))
				|| ($node instanceof StaticVar && self::writes($node->var, $name))
				|| ($node instanceof ClosureUse && $node->byRef && self::writes($node->var, $name))
				|| ($node instanceof Variable && !is_string($node->name))
				|| ($node instanceof FuncCall
					&& $node->name instanceof Name
					&& in_array($node->name->toLowerString(), ['extract', 'parse_str'], true)),
		) === null;
	}

	/**
	 * @param array<Expr> $exprs
	 */
	private static function writesAny(array $exprs, string $name): bool
	{
		foreach ($exprs as $expr) {
			if (self::writes($expr, $name)) {
				return true;
			}
		}

		return false;
	}

	private static function writes(Expr $target, string $name): bool
	{
		if ($target instanceof Variable) {
			return $target->name === $name;
		}

		if ($target instanceof Array_ || $target instanceof List_) {
			foreach ($target->items as $item) {
				if ($item !== null && self::writes($item->value, $name)) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Where the call entering the body is written, the caller's file and the call's end.
	 *
	 * @return string|null null for a body entered from outside or a closure
	 */
	public static function entering(Frame $frame): ?string
	{
		$caller = $frame->getCaller();
		$call = $frame->getCall();

		return $caller === null || $call === null ? null : $caller->getFile() . "\0" . $call->getEndFilePos();
	}

	/**
	 * Whether the identity is a template object the trace holds no creation of, or one that may be one.
	 */
	public static function isHeld(string $identity): bool
	{
		foreach (self::eitherOf($identity) as $member) {
			if (strncmp($member, self::HELD_PREFIX, strlen(self::HELD_PREFIX)) === 0) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array{string, string, string}|null the class, method and parameter of a template object the method
	 *   received from outside in a parameter it never writes: what its callers pass
	 */
	public function parameterOf(string $identity): ?array
	{
		return $this->parameters[$identity] ?? null;
	}

	/**
	 * @return array<string, true> the calls entering a body of another object where a template call's receiver held no
	 *   object the trace follows
	 */
	public function getUnattributedEntries(): array
	{
		return $this->unattributedEntries;
	}

	/**
	 * The method creating or receiving a template object whose creation the trace cannot attribute: its variables,
	 * filters, functions and tags are open.
	 */
	public function unattributedIn(string $identity): ?string
	{
		return $this->unattributed[$identity] ?? null;
	}

	/**
	 * Where a template object is created and of which class: by the template factory, by a control's createTemplate()
	 * on itself, or by `new`; a class argument the trace cannot read is a class it cannot name.
	 *
	 * @return Creation|null
	 */
	private function creation(Expr $expr, Frame $frame): ?array
	{
		$site = ['file' => $frame->getFile(), 'line' => $expr->getStartLine()];
		if ($expr instanceof New_) {
			$class = $this->newTemplateClass($expr, $frame);

			return $class === null
				? null
				: ['kind' => RenderContextFact::CREATED_BY_NEW, 'class' => $class, 'control' => null] + $site;
		}

		assert($expr instanceof MethodCall || $expr instanceof Expr\NullsafeMethodCall || $expr instanceof StaticCall);
		$unknown = ['kind' => RenderContextFact::CREATED_UNKNOWN, 'class' => null, 'control' => null] + $site;
		foreach ($expr->args as $arg) {
			if (!$arg instanceof Node\Arg || $arg->unpack) {
				return $unknown;
			}
		}

		$entry = $frame->getEntryClass();
		$lexical = $frame->getLexicalClass();
		$receiver = $expr instanceof StaticCall
			? $this->recognizer->staticCallReceiverClass($expr, $entry, $lexical)
			: $this->recognizer->classOfReceiverExpr($expr->var, $entry, $lexical)
				?? $this->createdBy($expr, $frame)['receiver'] ?? null;
		if ($receiver !== null && $receiver->is(UiTemplateFactory::class)) {
			$class = $this->createdClass(TemplateRecognizer::argValue($expr->args, 1, 'class'), $frame);
			if ($class === false) {
				return $unknown;
			}

			$control = TemplateRecognizer::argValue($expr->args, 0, 'control');
			$literal = $control === null ? null : $this->recognizer->literalType($control);
			if ($control === null || ($literal !== null && $literal->isNull()->yes())) {
				$kind = PhpRenderFacts::CONTROL_NONE;
			} elseif ($control instanceof Variable && $control->name === 'this') {
				$kind = PhpRenderFacts::CONTROL_SELF;
			} else {
				$kind = PhpRenderFacts::CONTROL_OTHER;
			}

			return ['kind' => RenderContextFact::CREATED_BY_FACTORY, 'class' => $class, 'control' => $kind] + $site;
		}

		$own = !$expr instanceof StaticCall
			? $expr->var instanceof Variable && $expr->var->name === 'this'
			: $expr->class instanceof Name && in_array(
				strtolower($expr->class->toString()),
				['self', 'parent', 'static'],
				true,
			);
		$class = $own ? $this->createdClass(TemplateRecognizer::argValue($expr->args, 0, 'class'), $frame) : false;

		return $class === false
			? $unknown
			: ['kind' => RenderContextFact::CREATED_BY_CONTROL, 'class' => $class, 'control' => null] + $site;
	}

	/**
	 * @return string|false|null the class a creation's class argument names: null for none (or null), false for one the
	 *   trace cannot name
	 */
	private function createdClass(?Expr $argument, Frame $frame)
	{
		if ($argument === null) {
			return null;
		}

		$literal = $this->recognizer->literalType($argument);
		if ($literal !== null && $literal->isNull()->yes()) {
			return null;
		}

		if (!$argument instanceof ClassConstFetch && !$argument instanceof String_) {
			return false;
		}

		$class = $this->recognizer->callableClassName($argument, $frame->getEntryClass(), $frame->getLexicalClass());

		return $class === null ? false : $this->reflectionProvider->getClass($class)->getName();
	}

	/**
	 * The template class `new` creates: a class of the bridge's template, never an engine or another object.
	 */
	private function newTemplateClass(New_ $new, Frame $frame): ?string
	{
		if (!$new->class instanceof Name) {
			return null;
		}

		$class = $this->recognizer->callableClassName(
			new ClassConstFetch($new->class, 'class'),
			$frame->getEntryClass(),
			$frame->getLexicalClass(),
		);
		if ($class === null) {
			return null;
		}

		$reflection = $this->reflectionProvider->getClass($class);

		return $reflection->isClass() && !$reflection->isAbstract() && $reflection->is(UiTemplate::class)
			? $reflection->getName()
			: null;
	}

	/**
	 * Whether a check of a template object's class holds: of the bridge's template, which is what Nette renders a Latte
	 * file by, or of a class the type of the object is one of.
	 */
	public function condition(Expr $condition, Frame $frame, PathState $state): ?bool
	{
		if (!$condition instanceof Expr\Instanceof_ || !$condition->class instanceof Name) {
			return null;
		}

		$identities = self::identities(Values::of($condition->expr, $frame, $state, $this->hooks()));
		$own = $identities !== [];
		foreach ($identities as [$identity, $engine]) {
			if ($engine) {
				return null;
			}

			$own = $own && $identity === TemplateTraceState::OWN;
		}

		$type = $identities === [] ? null : $this->typer->typeOf($condition->expr, $frame, $this->typedFiles);
		if ($type === null || !(new ObjectType(UiTemplate::class))->isSuperTypeOf($type)->yes()) {
			return null;
		}

		$class = $this->recognizer->callableClassName(
			new ClassConstFetch($condition->class, 'class'),
			$frame->getEntryClass(),
			$frame->getLexicalClass(),
		);
		if ($class === null) {
			return null;
		}

		$checked = new ObjectType($class);
		$declared = $own ? $this->recognizer->templatePropertyType($frame->getEntryClass()) : null;

		return $checked->isSuperTypeOf(new ObjectType(BridgeTemplate::class))->yes()
			|| $checked->isSuperTypeOf($type)->yes()
			|| ($declared !== null && $checked->isSuperTypeOf($declared)->yes())
			? true
			: null;
	}

	/**
	 * @return Creation|null the creation of a template object created in place, which no local holds
	 */
	public function creationOf(string $identity): ?array
	{
		return $this->freshCreations[$identity] ?? null;
	}

	/**
	 * @return array{string, bool}|null the template object and whether the expression is its engine
	 */
	private function receiver(Expr $expr, Frame $frame, PathState $state): ?array
	{
		$identities = self::identities(Values::of($expr, $frame, $state, $this->hooks()));
		if ($identities === []) {
			$held = $this->heldTemplate($expr, $frame);
			$entering = self::entering($frame);
			if ($held === null && $entering !== null && $frame->isForeign() && self::isParameter($expr, $frame)) {
				$this->unattributedEntries[$entering] = true;
			}

			return $held === null ? null : [$held, false];
		}

		if (count($identities) === 1) {
			return $identities[0];
		}

		$names = [];
		foreach ($identities as [$identity, $engine]) {
			if ($engine !== $identities[0][1]) {
				return null;
			}

			$names[] = $identity;
		}

		return [self::either($names), $identities[0][1]];
	}

	/**
	 * A value that may be one of several template objects on the path: an effect on it is one on each that may not
	 * happen.
	 *
	 * @param list<string> $identities
	 */
	private static function either(array $identities): string
	{
		sort($identities);

		return self::EITHER_PREFIX . implode(self::EITHER_SEPARATOR, $identities);
	}

	/**
	 * @return list<string>
	 */
	public static function eitherOf(string $identity): array
	{
		return strncmp($identity, self::EITHER_PREFIX, strlen(self::EITHER_PREFIX)) === 0
			? explode(self::EITHER_SEPARATOR, substr($identity, strlen(self::EITHER_PREFIX)))
			: [$identity];
	}

	/**
	 * The template objects and engines among the objects a value may be: an engine of a template is that template's.
	 *
	 * @param array<string, true> $ids
	 * @return list<array{string, bool}>
	 */
	private static function identities(array $ids): array
	{
		$identities = [];
		foreach ($ids as $id => $_) {
			if (ValueId::isCore($id)) {
				continue;
			}

			$identities[] = strncmp($id, self::LATTE_OF_PREFIX, strlen(self::LATTE_OF_PREFIX)) === 0
				? [substr($id, strlen(self::LATTE_OF_PREFIX)), true]
				: [$id, self::isEngine($id)];
		}

		return $identities;
	}

	/**
	 * The template objects and engines an expression the core does not read may be: the renderer's own template, one
	 * createTemplate() creates, the engine of a template object, and an engine of its own.
	 *
	 * @return array<string, true>
	 */
	public function value(Expr $expr, Frame $frame, PathState $state, ?string $assignedTo): array
	{
		if (
			$expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'getlatte'
		) {
			$ids = [];
			foreach (self::identities(Values::of($expr->var, $frame, $state, $this->hooks())) as [$identity, $engine]) {
				if (!$engine) {
					$ids[self::LATTE_OF_PREFIX . $identity] = true;
				}
			}

			return $ids;
		}

		if (
			$expr instanceof PropertyFetch
			&& $expr->var instanceof Variable
			&& $expr->var->name === 'this'
			&& $expr->name instanceof Identifier
			&& $this->isEngineValue($expr, $frame)
		) {
			if (!$frame->isForeign()) {
				return [self::ENGINE_PREFIX . 'property:' . $expr->name->toString() => true];
			}

			$ids = [];
			foreach (self::identities(Values::of($expr->var, $frame, $state, $this->hooks())) as [$identity, $engine]) {
				if (!$engine) {
					$ids[self::LATTE_OF_PREFIX . $identity] = true;
				}
			}

			return $ids;
		}

		$identity = $this->originIdentity($expr, $frame, $state, $assignedTo);
		if ($identity !== null) {
			return [$identity => true];
		}

		if ($expr instanceof New_ && $this->isEngineValue($expr, $frame)) {
			return [self::ENGINE_PREFIX . ($assignedTo === null
				? 'new:' . spl_object_id($expr)
				: self::local($frame, $assignedTo)) => true];
		}

		if ($assignedTo !== null && !$expr instanceof PropertyFetch && $this->isEngineValue($expr, $frame)) {
			return [self::ENGINE_PREFIX . self::local($frame, $assignedTo) => true];
		}

		return [];
	}

	private function isEngineValue(Expr $expr, Frame $frame): bool
	{
		return $this->engineValues[spl_object_id(
			$expr,
		) . "\0" . $frame->getKey() . "\0" . $frame->getEntryClass()->getName()]
			??= $this->typesEngine($expr, $frame);
	}

	private function typesEngine(Expr $expr, Frame $frame): bool
	{
		if (
			!$expr instanceof New_
			&& !$expr instanceof PropertyFetch
			&& !$expr instanceof MethodCall
			&& !$expr instanceof StaticCall
		) {
			return false;
		}

		$type = $this->typer->typeOf($expr, $frame, $this->typedFiles);

		return $type->getObjectClassNames() !== [] && (new ObjectType(LatteEngine::class))->isSuperTypeOf($type)->yes();
	}

	/**
	 * A template origin's object: the renderer's own template, the one being created, or a fresh one; a template of
	 * another object is not traced.
	 */
	private function originIdentity(Expr $expr, Frame $frame, PathState $state, ?string $assignedTo): ?string
	{
		$entry = $frame->getEntryClass();
		$lexical = $frame->getLexicalClass();
		$holder = null;
		if (
			$expr instanceof PropertyFetch
			&& $expr->name instanceof Identifier
			&& $expr->name->toString() === TemplateRecognizer::TEMPLATE_PROPERTY
		) {
			$holder = $expr->var;
		} elseif (
			$expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'gettemplate'
			&& $expr->args === []
		) {
			$holder = $expr->var;
		}

		if ($holder !== null) {
			$onThis = $holder instanceof Variable && $holder->name === 'this';
			if (
				(!$onThis || $frame->isForeign())
				&& ($this->isRenderer($holder, $frame, $state) || $this->isCreatedRenderer($holder, $frame, $state))
			) {
				return TemplateTraceState::OWN;
			}

			if ($frame->isForeign()) {
				return null;
			}
		}

		if ($expr instanceof New_ && $this->newTemplateClass($expr, $frame) !== null) {
			if (self::isCreateTemplateFrame($frame)) {
				return TemplateTraceState::CREATED;
			}

			return $assignedTo === null ? $this->fresh($expr, $frame) : self::local($frame, $assignedTo);
		}

		$created = $this->createdBy($expr, $frame);
		if ($created !== null) {
			if (self::isCreateTemplateFrame($frame)) {
				return TemplateTraceState::CREATED;
			}

			$identity = $assignedTo === null ? $this->fresh($expr, $frame) : self::local($frame, $assignedTo);
			if (!$created['attributed']) {
				$this->unattributed[$identity] = $frame->label();
			}

			return $identity;
		}

		$origin = $this->origins[spl_object_id($expr) . "\0" . $entry->getName() . "\0" . $lexical->getName()]
			??= $this->recognizer->isTemplateOrigin($expr, $entry, $lexical);
		if (!$origin) {
			return null;
		}

		if ($expr instanceof PropertyFetch) {
			return TemplateTraceState::OWN;
		}

		return ($expr instanceof MethodCall && $expr->var instanceof Variable && $expr->var->name === 'this')
			|| $expr instanceof StaticCall
			? TemplateTraceState::OWN
			: null;
	}

	private function fresh(Expr $expr, Frame $frame): string
	{
		$identity = 'fresh:' . spl_object_id($expr);
		if (!isset($this->freshCreations[$identity])) {
			$creation = $this->creation($expr, $frame);
			if ($creation !== null) {
				$this->freshCreations[$identity] = $creation;
			}
		}

		return $identity;
	}

	/**
	 * Whether the expression is the traced renderer itself: `$this` of a body the trace runs on it, or a value holding it.
	 */
	private function isRenderer(Expr $expr, Frame $frame, PathState $state): bool
	{
		return isset(Values::of($expr, $frame, $state, $this->hooks())[ValueId::ENTRY]);
	}

	/**
	 * Whether the expression is an object of the traced class a static method of it creates: no other renderer object
	 * exists there, so its template is the renderer's own.
	 */
	private function isCreatedRenderer(Expr $expr, Frame $frame, PathState $state): bool
	{
		if (!self::isStaticFrame($frame)) {
			return false;
		}

		$ids = Values::of($expr, $frame, $state, $this->hooks());
		foreach ($ids as $id => $_) {
			if (!ValueId::isAllocation($id) || ValueId::allocatedClass($id) !== $frame->getEntryClass()->getName()) {
				return false;
			}
		}

		return $ids !== [];
	}

	public static function createsTheRenderer(ClassReflection $class, Frame $frame): bool
	{
		return self::isStaticFrame($frame) && $class->getName() === $frame->getEntryClass()->getName();
	}

	private static function isStaticFrame(Frame $frame): bool
	{
		$node = $frame->getNode();

		return !$frame->isForeign() && !$frame->isFree() && $node instanceof ClassMethod && $node->isStatic();
	}

	/**
	 * The template objects a value may be or hold: a template or engine, the renderer, an array or a choice of such, a
	 * closure capturing one by reference; `[$this, 'method']` names a method run as an outside caller may call it.
	 *
	 * @return list<string>
	 */
	private function carriers(Expr $expr, Frame $frame, PathState $state): array
	{
		if ($expr instanceof Array_) {
			if (
				count($expr->items) === 2
				&& $expr->items[1]->value instanceof String_
				&& $expr->items[0]->key === null
				&& $this->isRenderer($expr->items[0]->value, $frame, $state)
			) {
				return [];
			}

			$found = [];
			foreach ($expr->items as $item) {
				$found = array_merge($found, $this->carriers($item->value, $frame, $state));
			}

			return array_values(array_unique($found));
		}

		if ($expr instanceof Expr\Ternary) {
			return array_values(array_unique(array_merge(
				$this->carriers($expr->if ?? $expr->cond, $frame, $state),
				$this->carriers($expr->else, $frame, $state),
			)));
		}

		if ($expr instanceof BinaryOp\Coalesce) {
			return array_values(array_unique(array_merge(
				$this->carriers($expr->left, $frame, $state),
				$this->carriers($expr->right, $frame, $state),
			)));
		}

		if ($expr instanceof Expr\Match_) {
			$found = [];
			foreach ($expr->arms as $arm) {
				$found = array_merge($found, $this->carriers($arm->body, $frame, $state));
			}

			return array_values(array_unique($found));
		}

		if ($expr instanceof Assign || $expr instanceof Expr\AssignRef) {
			return $this->carriers($expr->expr, $frame, $state);
		}

		if ($expr instanceof Closure) {
			$found = [];
			foreach ($expr->uses as $use) {
				if ($use->byRef) {
					$found = array_merge($found, $this->carriers($use->var, $frame, $state));
				}
			}

			return array_values(array_unique($found));
		}

		return self::carried(Values::reachable(Values::of($expr, $frame, $state, $this->hooks()), $state));
	}

	/**
	 * The template objects the objects a value may be carry: the renderer its own template.
	 *
	 * @param array<string, true> $ids
	 * @return list<string>
	 */
	private static function carried(array $ids): array
	{
		$found = isset($ids[ValueId::ENTRY]) ? [TemplateTraceState::OWN] : [];
		foreach (self::identities($ids) as [$identity]) {
			if (!in_array($identity, $found, true)) {
				$found[] = $identity;
			}
		}

		return $found;
	}

	public function handsOver(Expr\CallLike $call, Frame $frame, PathState $state): bool
	{
		if ($call instanceof New_ && $this->sentAtOnce($call, $frame, $state)) {
			return false;
		}

		$values = [];
		if ($call instanceof MethodCall || $call instanceof Expr\NullsafeMethodCall) {
			if (!$this->isDomainCall($call, $frame, $state)) {
				$values[] = $call->var;
			}
		} elseif ($call instanceof StaticCall && $call->class instanceof Expr) {
			$values[] = $call->class;
		} elseif ($call instanceof Expr\FuncCall && $call->name instanceof Expr) {
			$values[] = $call->name;
		}

		if (!$call->isPartialFunctionApplication()) {
			foreach ($call->getArgs() as $arg) {
				$values[] = $arg->value;
			}
		}

		foreach ($values as $value) {
			if ($this->carriers($value, $frame, $state) !== []) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the call is of a method of a template object or its engine whose effect the domain reads off the statement
	 * itself, whatever class the receiver is typed with.
	 *
	 * @param MethodCall|Expr\NullsafeMethodCall $call
	 */
	private function isDomainCall(Expr $call, Frame $frame, PathState $state): bool
	{
		return $call->name instanceof Identifier
			&& in_array(strtolower($call->name->toString()), TemplateApi::METHODS, true)
			&& $this->receiver($call->var, $frame, $state) !== null;
	}

	/**
	 * Every template object a call whose body is not read is handed may have any variable, filter, function and tag
	 * afterwards.
	 *
	 * @return list<Effect>
	 */
	public function opaqueEffects(OpaqueCall $opaque, Frame $frame, PathState $state): array
	{
		$call = $opaque->getCall();
		$identities = [];
		$renderer = false;
		foreach ($opaque->getHanded() as $value) {
			if (
				($call instanceof MethodCall || $call instanceof Expr\NullsafeMethodCall)
				&& $value === $call->var
				&& $this->isDomainCall($call, $frame, $state)
			) {
				continue;
			}

			if ($this->isRenderer($value, $frame, $state)) {
				$renderer = true;

				continue;
			}

			foreach ($this->carriers($value, $frame, $state) as $identity) {
				$identities[$identity] = true;
			}
		}

		return array_merge(
			self::openings(array_keys($identities), CallableFact::OPEN_UNREAD_CALL),
			$renderer && !isset($identities[TemplateTraceState::OWN])
				? self::openings([TemplateTraceState::OWN], CallableFact::OPEN_RENDERER_UNREAD_CALL)
				: [],
		);
	}

	/**
	 * A template object assigned anywhere but to a local holding it (a property, an array element, a closure capturing
	 * it) is out of the trace's sight from there on.
	 *
	 * @param Assign|Expr\AssignRef $assign
	 * @return list<Effect>
	 */
	private function escapes(Expr $assign, Frame $frame, PathState $state): array
	{
		$var = $assign->var;
		while ($var instanceof ArrayDimFetch) {
			$var = $var->var;
		}

		$value = Values::reachable(Values::of($assign, $frame, $state, $this->hooks()), $state);
		$held = ($assign->var instanceof Variable && is_string($assign->var->name))
			|| ($var instanceof PropertyFetch && $this->heldByAllocations($var->var, $frame, $state))
			? self::carried($value)
			: [];
		$renderer = !in_array(TemplateTraceState::OWN, $held, true) && isset($value[ValueId::ENTRY]);
		if ($renderer) {
			$held[] = TemplateTraceState::OWN;
		}

		$stored = $this->carriers($assign->expr, $frame, $state);
		$closure = $assign->var instanceof Variable ? null : $assign->expr;
		if ($closure instanceof Closure) {
			foreach ($closure->uses as $use) {
				if (!$use->byRef) {
					$stored = array_merge($stored, $this->carriers($use->var, $frame, $state));
				}
			}
		} elseif ($closure instanceof ArrowFunction) {
			$parameters = [];
			foreach ($closure->params as $param) {
				if ($param->var instanceof Variable && is_string($param->var->name)) {
					$parameters[$param->var->name] = true;
				}
			}

			foreach ((new NodeFinder())->findInstanceOf([$closure->expr], Variable::class) as $variable) {
				if (is_string($variable->name) && $variable->name !== 'this' && !isset($parameters[$variable->name])) {
					$stored = array_merge($stored, $this->carriers($variable, $frame, $state));
				}
			}
		}

		return array_merge(
			$renderer ? self::openings([TemplateTraceState::OWN], CallableFact::OPEN_RENDERER_STORED) : [],
			self::openings(array_values(array_diff(array_unique($stored), $held)), CallableFact::OPEN_STORED),
		);
	}

	/**
	 * Whether the objects holding a value stored into one of their fields are all objects the trace keeps the fields of.
	 */
	private function heldByAllocations(Expr $holder, Frame $frame, PathState $state): bool
	{
		$ids = Values::of($holder, $frame, $state, $this->hooks());
		foreach ($ids as $id => $_) {
			if (!ValueId::isAllocation($id)) {
				return false;
			}
		}

		return $ids !== [];
	}

	/**
	 * Every template object reached from objects leaving the trace's sight is open from there on.
	 *
	 * @param array<string, true> $ids
	 * @return list<Effect>
	 */
	public function escapedEffects(array $ids, PathState $state): array
	{
		$reached = Values::reachable($ids, $state);
		$identities = [];
		foreach (self::identities($reached) as [$identity]) {
			$identities[$identity] = true;
		}

		return array_merge(
			self::openings(array_keys($identities), CallableFact::OPEN_STORED),
			isset($reached[ValueId::ENTRY]) && !isset($identities[TemplateTraceState::OWN])
				? self::openings([TemplateTraceState::OWN], CallableFact::OPEN_RENDERER_STORED)
				: [],
		);
	}

	/**
	 * Every template object reached from objects handed to code reaching the body's scope is open: an included file or
	 * evaluated code may change it as the body could, any other statement keeps it where the trace does not follow it.
	 *
	 * @param array<string, true> $ids
	 * @return list<Effect>
	 */
	public function exposedEffects(array $ids, Stmt $stmt, PathState $state): array
	{
		$included = (new NodeFinder())->findFirst(
			[$stmt],
			static fn (Node $node): bool => $node instanceof Include_ || $node instanceof Expr\Eval_,
		) !== null;
		if (!$included) {
			return $this->escapedEffects($ids, $state);
		}

		$reached = Values::reachable($ids, $state);
		$identities = isset($reached[ValueId::ENTRY]) ? [TemplateTraceState::OWN => true] : [];
		foreach (self::identities($reached) as [$identity]) {
			$identities[$identity] = true;
		}

		return self::openings(array_keys($identities), CallableFact::OPEN_INCLUDE);
	}

	/**
	 * @param list<string> $identities
	 * @param CallableFact::OPEN_* $reason
	 * @return list<Effect>
	 */
	private static function openings(array $identities, string $reason): array
	{
		$effects = [];
		foreach ($identities as $identity) {
			foreach ([
				TemplateRegistry::VARIABLE,
				TemplateRegistry::FILTER,
				TemplateRegistry::FUNCTION,
				TemplateRegistry::TAG,
			] as $type) {
				$effects[] = ['kind' => 'open', 'identity' => $identity, 'type' => $type, 'reason' => $reason];
			}
		}

		return $effects;
	}

	/**
	 * @param list<string> $readSet
	 */
	public function receiverClass(Expr $receiver, Frame $frame, array &$readSet): ?ClassReflection
	{
		$classNames = TypeCombinator::removeNull(
			$this->typer->typeOf($receiver, $frame, $readSet),
		)->getObjectClassNames();
		if (count($classNames) !== 1 || !$this->recognizer->hasClass($classNames[0])) {
			return null;
		}

		return $this->recognizer->classReflectionOfType(new ObjectType($classNames[0]));
	}

	private static function isCreateTemplateFrame(Frame $frame): bool
	{
		$node = $frame->getNode();

		return $node instanceof ClassMethod && $node->name->toLowerString() === 'createtemplate';
	}

	private static function local(Frame $frame, string $name): string
	{
		return 'local:' . $frame->getKey() . ':' . $name;
	}

}
