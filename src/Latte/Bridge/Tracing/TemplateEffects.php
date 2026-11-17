<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Latte\Engine as LatteEngine;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Presenter as UiPresenter;
use Nette\Application\UI\TemplateFactory as UiTemplateFactory;
use OriPhpstan\Nette\Forms\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Locator\LocatorCall;
use OriPhpstan\Nette\Latte\Locator\TemplateLocators;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Compose\OpaqueCall;
use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
use OriPhpstan\Nette\Tracing\Summary\BodyNodes;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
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
use Throwable;
use function array_filter;
use function array_flip;
use function array_keys;
use function array_merge;
use function array_shift;
use function array_unique;
use function array_values;
use function count;
use function get_class;
use function in_array;
use function is_array;
use function is_string;
use function ltrim;
use function preg_match;
use function spl_object_id;
use function strlen;
use function strncmp;
use function strpos;
use function strtolower;
use function substr;

// The effects of one statement on the template objects of the Latte domain, for the class a body is composed for.
// A template object is named by where it comes from: the renderer's own template, the one createTemplate() builds
// (inside an override), one a local holds, or one created in place.
/**
 * @phpstan-type Effect array{kind: 'init', identity: string, fromCreate: bool}|array{kind: 'callable', identity: string, type: TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG, name: string, fact: CallableFact}|array{kind: 'open', identity: string, type: TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG|TemplateRegistry::VARIABLE, reason: CallableFact::OPEN_*}|array{kind: 'setFile', identity: string, path: string|null}|array{kind: 'render', identity: string, hasFile: bool, path: string|null, params: list<array{string, Type, bool}>|null}|array{kind: 'assign', identity: string, name: string, type: Type, part: bool, maybe?: bool}
 */
final class TemplateEffects
{

	private const CALLABLE_NAME_PATTERN = '~^[a-z_][a-z0-9_]*$~i';

	private const RENDER_METHODS = ['render', 'rendertostring'];

	private const VARIABLE_METHODS = ['setparameters', 'add'];

	private const ENGINE_PREFIX = 'engine:';

	public const PROVIDER_PREFIX = '@provider:';

	private TemplateRecognizer $recognizer;

	private AssignedValueTyper $typer;

	private TemplatePathResolver $paths;

	private CallResolver $calls;

	private MethodSummaries $summaries;

	/** @var array<string, array{templates: array<string, string>, engines: array<string, string>}> */
	private array $origins = [];

	/** @var array<string, bool> */
	private array $reassigned = [];

	private ?TemplateLocators $locators;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, array{file: string, line: int, locator: string, call: string, targets: list<array{kind: string, path: string}>|null, listings: list<string>, inputs: list<string>}> */
	private array $located = [];

	public function __construct(
		TemplateRecognizer $recognizer,
		AssignedValueTyper $typer,
		TemplatePathResolver $paths,
		CallResolver $calls,
		MethodSummaries $summaries,
		ReflectionProvider $reflectionProvider,
		?TemplateLocators $locators = null
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->locators = $locators;
		$this->recognizer = $recognizer;
		$this->typer = $typer;
		$this->paths = $paths;
		$this->calls = $calls;
		$this->summaries = $summaries;
	}

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	public function of(Stmt $stmt, Frame $frame, $node, array &$readSet): array
	{
		$origins = $this->originsOf($frame, $node);
		$included = $stmt instanceof Expression
			? ($stmt->expr instanceof Assign ? $stmt->expr->expr : $stmt->expr)
			: null;
		if ($included instanceof Include_) {
			return self::includeOpenings($origins);
		}

		if ($stmt instanceof Echo_) {
			$effects = [];
			foreach ($stmt->exprs as $echoed) {
				$render = $this->render($echoed, $frame, $origins, $readSet)
					?? $this->stringRender($echoed, $frame, $origins);
				foreach ($render === null ? $this->locatedRenders($echoed, $frame, $readSet) : [$render] as $effect) {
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

		$render = $this->render($expr, $frame, $origins, $readSet);
		if ($render !== null) {
			return [$render];
		}

		$located = $this->locatedRenders($expr, $frame, $readSet);
		if ($located !== []) {
			return $located;
		}

		$nested = $this->nestedRenders(
			$stmt instanceof Expression ? $stmt->expr : $expr,
			$expr,
			$frame,
			$origins,
			$readSet,
		);

		return $nested === []
			? $this->statementEffects($stmt, $expr, $frame, $origins, $readSet)
			: array_merge($nested, $this->statementEffects($stmt, $expr, $frame, $origins, $readSet));
	}

	// A template object rendered inside the statement, wherever the expression stands: cast or converted to a string
	// (`(string) $template`, `"{$template}"`, `'' . $template`), or rendered (`$template->renderToString()`) in an
	// assignment, an array, an argument, a condition. Not inside a closure, which runs where it is called.

	/**
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	private function nestedRenders(Expr $root, Expr $top, Frame $frame, array $origins, array &$readSet): array
	{
		$effects = [];
		$queue = [$root];
		while ($queue !== []) {
			$node = array_shift($queue);
			if ($node instanceof Closure || $node instanceof ArrowFunction || $node instanceof Node\Stmt\Class_) {
				continue;
			}

			if ($node instanceof Expr && $node !== $top) {
				$render = $this->render($node, $frame, $origins, $readSet);
				if ($render !== null) {
					$effects[] = $render;

					continue;
				}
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
				$render = $part instanceof Expr ? $this->stringRender($part, $frame, $origins) : null;
				if ($render !== null && !($node instanceof Expr\Cast\String_ && $node === $top)) {
					$effects[] = $render;
				}
			}

			foreach ($node->getSubNodeNames() as $name) {
				// @phpstan-ignore property.dynamicName
				$sub = $node->$name;
				foreach (is_array($sub) ? $sub : [$sub] as $child) {
					if ($child instanceof Node) {
						$queue[] = $child;
					}
				}
			}
		}

		return $effects;
	}

	/**
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	private function statementEffects(Stmt $stmt, Expr $expr, Frame $frame, array $origins, array &$readSet): array
	{
		$tags = $this->tagRegistrations($stmt, $expr, $frame, $origins, $readSet);
		if ($tags !== null) {
			return $tags;
		}

		if ($stmt instanceof Expression && ($stmt->expr instanceof Assign || $stmt->expr instanceof AssignOp)) {
			$assignment = $this->assignment($stmt->expr, $frame, $origins, $readSet);
			if ($assignment !== null) {
				return [$assignment];
			}
		}

		if ($stmt instanceof Expression && ($stmt->expr instanceof Assign || $stmt->expr instanceof Expr\AssignRef)) {
			$init = $stmt->expr instanceof Assign ? $this->init($stmt->expr, $frame) : null;

			return $init === null ? $this->escapes($stmt->expr, $frame, $origins) : [$init];
		}

		if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall) {
			return [];
		}

		$call = $stmt->expr;
		if (!$call->name instanceof Identifier) {
			return [];
		}

		$method = strtolower($call->name->toString());
		$receiver = $this->receiver($call->var, $frame, $origins);
		if ($receiver === null) {
			return [];
		}

		[$identity, $engine] = $receiver;

		if ($method === 'setfile' && !$engine) {
			$argument = $this->recognizer->firstArgValue($call->args);

			return [[
				'kind' => 'setFile',
				'identity' => $identity,
				'path' => $argument === null ? null : $this->filePath($argument, $frame, $readSet),
			]];
		}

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
			),
		]];
	}

	// An included file runs in the scope of the body: what it does to a template object a local holds is not traced.

	/**
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @return list<Effect>
	 */
	private static function includeOpenings(array $origins): array
	{
		$identities = [];
		foreach ([$origins['templates'], $origins['engines']] as $held) {
			foreach ($held as $identity) {
				if (!in_array($identity, $identities, true)) {
					$identities[] = $identity;
				}
			}
		}

		$effects = [];
		foreach ($identities as $identity) {
			foreach ([
				TemplateRegistry::VARIABLE,
				TemplateRegistry::FILTER,
				TemplateRegistry::FUNCTION,
				TemplateRegistry::TAG,
			] as $type) {
				$effects[] = [
					'kind' => 'open',
					'identity' => $identity,
					'type' => $type,
					'reason' => CallableFact::OPEN_INCLUDE,
				];
			}
		}

		return $effects;
	}

	/**
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	private function locatedRenders(Expr $expr, Frame $frame, array &$readSet): array
	{
		if ($this->locators === null) {
			return [];
		}

		$locators = $this->locators;
		$effects = [];
		foreach ((new NodeFinder())->find(
			[$expr],
			static fn (Node $node): bool => ($node instanceof MethodCall || $node instanceof StaticCall)
				&& $node->name instanceof Identifier
				&& $locators->locates($node->name->toString()),
		) as $call) {
			if (!$call instanceof MethodCall && !$call instanceof StaticCall) {
				continue;
			}

			$target = $this->calledMethod($call, $frame, $readSet);
			$match = $target === null ? null : $locators->forMethod($target);
			if ($match === null) {
				continue;
			}

			[$locator, $method] = $match;
			$locatorFile = $locators->getFiles()[get_class($locator)] ?? '';

			$arguments = [];
			$strings = [];
			foreach ($call->getArgs() as $argument) {
				$arguments[] = $argument;
				if ($argument->value instanceof String_) {
					$strings[] = $argument->value->value;

					continue;
				}

				$constants = $this->typer->typeOf($argument->value, $frame, $readSet)->getConstantStrings();
				$strings[] = count($constants) === 1 ? $constants[0]->getValue() : null;
			}

			$question = new LocatorCall($method, $frame->getFile(), $arguments, $strings, $this->reflectionProvider);
			try {
				$answer = $locator->locate($question);
			} catch (Throwable $e) {
				$answer = null;
			}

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
				'listings' => $question->getListingInputs(),
				'inputs' => array_values(array_filter(
					array_merge([$locatorFile], $question->getFileInputs()),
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

			if ($params !== null && $answer->getAddedVariables() !== []) {
				$added = array_flip($answer->getAddedVariables());
				$kept = [];
				foreach ($params as $param) {
					if (!isset($added[$param[0]])) {
						$kept[] = $param;
					}
				}

				foreach ($answer->getAddedVariables() as $name) {
					$kept[] = [$name, new MixedType(), false];
				}

				$params = $kept;
			}

			$path = TemplateFiles::encode($targets);
			if (!is_string($path)) {
				continue;
			}

			$identity = 'located:' . $frame->getKey() . ':' . spl_object_id($call);
			$effects[] = [
				'kind' => 'render',
				'identity' => $answer->hasFactoryDefaults() ? 'fresh:' . $identity : self::ENGINE_PREFIX . $identity,
				'hasFile' => true,
				'path' => $path,
				'params' => $params,
			];
		}

		return $effects;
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
	 * @return list<array{file: string, line: int, locator: string, call: string, targets: list<array{kind: string, path: string}>|null, listings: list<string>, inputs: list<string>}>
	 */
	public function getLocated(): array
	{
		return array_values($this->located);
	}

	/**
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @param list<string> $readSet
	 * @return list<Effect>|null
	 */
	private function tagRegistrations(Stmt $stmt, Expr $expr, Frame $frame, array $origins, array &$readSet): ?array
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
			$receiver = $this->receiver($assign->var->var->var, $frame, $origins);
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
				static fn (Node $node): bool => $node instanceof StaticCall || $node instanceof MethodCall,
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

			$receiver = $this->receiver($compiler->var, $frame, $origins);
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

		$receiver = $this->receiver($target, $frame, $origins);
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
			if ((!$call instanceof MethodCall && !$call instanceof StaticCall) || !$call->name instanceof Identifier) {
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

		$class = $this->recognizer->classReflectionOfType(new ObjectType($className));
		if ($class === null) {
			return null;
		}

		$native = $class->getNativeReflection();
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

		$node = $this->summaries->methodNodesByLine($file)[$startLine] ?? null;
		if ($node === null) {
			return null;
		}

		$readSet[] = $file;
		$parent = $method->getDeclaringClass()->getParentClass();

		return [$node, $parent === false ? null : $parent->getName()];
	}

	// `$template->x = …` (and `??=`, a compound assignment, a write into an element of x), `$template->$name = …` opening
	// the variable set.

	/**
	 * @param Assign|AssignOp $assign
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @param list<string> $readSet
	 * @return array{kind: 'open', identity: string, type: TemplateRegistry::VARIABLE, reason: CallableFact::OPEN_*}|array{kind: 'assign', identity: string, name: string, type: Type, part: bool, maybe?: bool}|null
	 */
	private function assignment(Expr $assign, Frame $frame, array $origins, array &$readSet): ?array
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

		$receiver = $this->receiver($target->var, $frame, $origins);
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
			$type = $this->typer->typeOf($assign->expr, $frame, $readSet);
		} elseif ($assign instanceof Coalesce) {
			$type = $this->typer->typeOf($assign->expr, $frame, $readSet);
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
		];
	}

	// setParameters([...]) and add('x', …) assign each named variable; an array or a name the trace cannot read opens
	// the variable set.

	/**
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
				'type' => $this->typer->typeOf($value, $frame, $readSet),
				'part' => false,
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

				$params[] = [$item->key->value, $this->typer->typeOf($item->value, $frame, $readSet), false];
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

	// A local the method builds an array in: one literal or `+` of literals, or the argument a call of the method passes
	// for the parameter of that name, then element writes - each a parameter, maybe unless written by a statement of
	// the method's own body. Anything else binding the local opens the set.

	/**
	 * @param list<string> $readSet
	 * @return list<array{string, Type, bool}>|null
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
			$params[] = [$write[0], $this->typer->typeOf($write[1], $frame, $readSet), $write[2]];
		}

		return $params;
	}

	// A local handed to a by-reference parameter may be changed by the callee in any way.

	/**
	 * @param array<Node> $stmts
	 * @param list<string> $readSet
	 */
	private function passedByReference(string $name, array $stmts, Frame $frame, array &$readSet): bool
	{
		foreach (BodyNodes::find($stmts, static fn (Node $node): bool => $node instanceof Expr\CallLike) as $call) {
			if (!$call instanceof Expr\CallLike || $call->isFirstClassCallable()) {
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

	// A method of the traced object building the array it returns - every return the same keys; a key some return
	// lacks is maybe.

	/**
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

		$method = $this->summaries->methodNodesByLine($file)[$startLine] ?? null;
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
			$file . ':' . $startLine,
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

	// An object of a class with public properties - the template's parameters, as Latte reads them.

	/**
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
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @param list<string> $readSet
	 * @return array{kind: 'render', identity: string, hasFile: bool, path: string|null, params: list<array{string, Type, bool}>|null}|null
	 */
	private function render(Expr $expr, Frame $frame, array $origins, array &$readSet): ?array
	{
		if ($expr instanceof Expr\Cast\String_) {
			return $this->stringRender($expr->expr, $frame, $origins);
		}

		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| !in_array(strtolower($expr->name->toString()), self::RENDER_METHODS, true)
		) {
			return null;
		}

		$receiver = $this->receiver($expr->var, $frame, $origins);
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
		];
	}

	// A template object turned into a string renders it (Template::__toString()).

	/**
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @return array{kind: 'render', identity: string, hasFile: bool, path: string|null, params: list<array{string, Type, bool}>|null}|null
	 */
	private function stringRender(Expr $expr, Frame $frame, array $origins): ?array
	{
		$receiver = $this->receiver($expr, $frame, $origins);
		if ($receiver === null || $receiver[1]) {
			return null;
		}

		return ['kind' => 'render', 'identity' => $receiver[0], 'hasFile' => false, 'path' => null, 'params' => []];
	}

	// The renders of a call the model answers for that ends the request, whose statement then runs no further: the
	// template a presenter sends (`sendTemplate($template)`, `sendResponse(new TextResponse($template))`, which renders
	// it when sent) and a template rendered in its arguments (`sendJson(['html' => (string) $template])`).

	/**
	 * @param MethodCall|Expr\NullsafeMethodCall|StaticCall $call
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	public function boundaryRenders(ReflectionMethod $target, $call, Frame $frame, array &$readSet): array
	{
		if ($call->isFirstClassCallable()) {
			return [];
		}

		$origins = $this->originsOf($frame, $frame->getNode());
		$effects = [];
		$argument = $call->getArgs()[0]->value ?? null;
		if ($target->getDeclaringClass()->getName() === UiPresenter::class && $argument !== null) {
			$method = strtolower($target->getName());
			$sent = null;
			if ($method === 'sendtemplate') {
				$sent = $argument;
			} elseif ($method === 'sendresponse' && $argument instanceof New_ && $this->isTextResponse($argument)) {
				$sent = $argument->isFirstClassCallable() ? null : ($argument->getArgs()[0]->value ?? null);
			}

			$render = $sent === null ? null : $this->stringRender($sent, $frame, $origins);
			if ($render !== null) {
				$effects[] = $render;
			}
		}

		foreach ($call->getArgs() as $arg) {
			foreach ((new NodeFinder())->find(
				[$arg->value],
				static fn (Node $node): bool => $node instanceof Expr\Cast\String_ || $node instanceof MethodCall,
			) as $nested) {
				$render = $nested instanceof Expr ? $this->render($nested, $frame, $origins, $readSet) : null;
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

	// A text response a presenter sends at once is the send of the template it is given, not a store of it.
	private function sentAtOnce(New_ $new, Frame $frame): bool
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
				&& !$call->isFirstClassCallable()
				&& ($call->getArgs()[0]->value ?? null) === $new
				&& $this->isRenderer($call->var, $frame)
			) {
				return true;
			}
		}

		return false;
	}

	// The file argument as one value: a literal path, the encoded alternatives, or null when nothing names it.

	/**
	 * @param list<string> $readSet
	 */
	private function filePath(Expr $argument, Frame $frame, array &$readSet): ?string
	{
		$file = TemplateFiles::encode($this->paths->alternatives($argument, $frame, $readSet));

		return $file === TemplateRegistry::FILE_OPAQUE ? null : $file;
	}

	// An engine of its own - created in place, held in a property or a local - rather than a template's.
	public static function isEngine(string $identity): bool
	{
		return strncmp($identity, self::ENGINE_PREFIX, strlen(self::ENGINE_PREFIX)) === 0;
	}

	/**
	 * @return array{kind: 'init', identity: string, fromCreate: bool}|null
	 */
	private function init(Assign $assign, Frame $frame): ?array
	{
		if (
			$assign->var instanceof Variable
			&& is_string($assign->var->name)
			&& isset($this->originsOf($frame, $frame->getNode())['engines'][$assign->var->name])
			&& self::isEngine($this->originsOf($frame, $frame->getNode())['engines'][$assign->var->name])
		) {
			return [
				'kind' => 'init',
				'identity' => $this->originsOf($frame, $frame->getNode())['engines'][$assign->var->name],
				'fromCreate' => false,
			];
		}

		if (
			!$assign->var instanceof Variable
			|| !is_string($assign->var->name)
			|| !$this->recognizer->isTrustedCreateTemplateCall(
				$assign->expr,
				$frame->getEntryClass(),
				$frame->getLexicalClass(),
			)
			|| self::isCreateTemplateFrame($frame)
		) {
			return null;
		}

		$call = $assign->expr;
		$fromCreate = true;
		if ($call instanceof MethodCall) {
			$receiver = $this->recognizer->classOfReceiverExpr(
				$call->var,
				$frame->getEntryClass(),
				$frame->getLexicalClass(),
			);
			$fromCreate = $receiver === null || !$receiver->is(UiTemplateFactory::class);
		} elseif ($call instanceof StaticCall) {
			$receiver = $this->recognizer->staticCallReceiverClass(
				$call,
				$frame->getEntryClass(),
				$frame->getLexicalClass(),
			);
			$fromCreate = $receiver === null || !$receiver->is(UiTemplateFactory::class);
		}

		return ['kind' => 'init', 'identity' => self::local($frame, $assign->var->name), 'fromCreate' => $fromCreate];
	}

	/**
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @return array{string, bool}|null the template object and whether the expression is its engine
	 */
	private function receiver(Expr $expr, Frame $frame, array $origins): ?array
	{
		if ($expr instanceof Variable && is_string($expr->name)) {
			if ($expr->name === 'this') {
				$bound = $frame->boundThis();

				return $bound === null
					? null
					: $this->receiver($bound[0], $bound[1], $this->originsOf($bound[1], $bound[1]->getNode()));
			}

			if (isset($origins['templates'][$expr->name])) {
				return [$origins['templates'][$expr->name], false];
			}

			if (isset($origins['engines'][$expr->name])) {
				return [$origins['engines'][$expr->name], true];
			}

			$captured = $this->captured($expr->name, $frame);
			if ($captured !== null) {
				return $this->receiver($captured, $frame->getEnclosing() ?? $frame, $this->originsOf(
					$frame->getEnclosing() ?? $frame,
					($frame->getEnclosing() ?? $frame)->getNode(),
				));
			}

			return $this->boundReceiver($expr->name, $frame);
		}

		if (
			$frame->isForeign()
			&& $expr instanceof PropertyFetch
			&& $expr->var instanceof Variable
			&& $expr->var->name === 'this'
		) {
			$template = $this->receiver($expr->var, $frame, $origins);

			return $template !== null && !$template[1] && $this->isEngineValue($expr, $frame)
				? [$template[0], true]
				: null;
		}

		if (
			$expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'getlatte'
		) {
			$template = $this->receiver($expr->var, $frame, $origins);

			return $template === null || $template[1] ? null : [$template[0], true];
		}

		if (
			$expr instanceof PropertyFetch
			&& $expr->var instanceof Variable
			&& $expr->var->name === 'this'
			&& $expr->name instanceof Identifier
			&& $this->isEngineValue($expr, $frame)
		) {
			return [self::ENGINE_PREFIX . 'property:' . $expr->name->toString(), true];
		}

		if ($expr instanceof New_ && $this->isEngineValue($expr, $frame)) {
			return [self::ENGINE_PREFIX . 'new:' . spl_object_id($expr), true];
		}

		$identity = $this->originIdentity($expr, $frame);

		return $identity === null ? null : [$identity, false];
	}

	// A parameter the body never reassigns holds what the call passes: a template object of the caller.

	/**
	 * @return array{string, bool}|null
	 */
	private function boundReceiver(string $name, Frame $frame): ?array
	{
		$node = $frame->getNode();
		if ((!$node instanceof ClassMethod && !$node instanceof Function_) || $this->reassigns($node, $name)) {
			return null;
		}

		$bound = $frame->boundParameter($name);
		if ($bound === null) {
			return null;
		}

		[$argument, $caller] = $bound;

		return $this->receiver($argument, $caller, $this->originsOf($caller, $caller->getNode()));
	}

	/**
	 * @param ClassMethod|Function_|Closure $node
	 */
	private function reassigns($node, string $name): bool
	{
		return $this->reassigned[spl_object_id($node) . "\0" . $name] ??= BodyNodes::find(
			$node->stmts ?? [],
			static fn (Node $candidate): bool => ($candidate instanceof Assign
					|| $candidate instanceof AssignOp
					|| $candidate instanceof Expr\AssignRef)
				&& $candidate->var instanceof Variable
				&& $candidate->var->name === $name,
		) !== [];
	}

	private function isEngineValue(Expr $expr, Frame $frame): bool
	{
		if (
			!$expr instanceof New_
			&& !$expr instanceof PropertyFetch
			&& !$expr instanceof MethodCall
			&& !$expr instanceof StaticCall
		) {
			return false;
		}

		$readSet = [];
		$type = $this->typer->typeOf($expr, $frame, $readSet);

		return $type->getObjectClassNames() !== [] && (new ObjectType(LatteEngine::class))->isSuperTypeOf($type)->yes();
	}

	// A template origin's object: the renderer's own template, the one being created, or a fresh one; a template
	// of another object is not traced.
	private function originIdentity(Expr $expr, Frame $frame): ?string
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
			if ((!$onThis || $frame->isForeign()) && $this->isRenderer($holder, $frame)) {
				return TemplateTraceState::OWN;
			}

			if ($frame->isForeign()) {
				return null;
			}
		}

		if (!$this->recognizer->isTemplateOrigin($expr, $entry, $lexical)) {
			return null;
		}

		if ($this->recognizer->isTrustedCreateTemplateCall($expr, $entry, $lexical)) {
			return self::isCreateTemplateFrame($frame) ? TemplateTraceState::CREATED : 'fresh:' . spl_object_id($expr);
		}

		if ($expr instanceof PropertyFetch) {
			return TemplateTraceState::OWN;
		}

		return ($expr instanceof MethodCall && $expr->var instanceof Variable && $expr->var->name === 'this')
			|| $expr instanceof StaticCall
			? TemplateTraceState::OWN
			: null;
	}

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 * @return array{templates: array<string, string>, engines: array<string, string>}
	 */
	private function originsOf(Frame $frame, $node): array
	{
		$key = $frame->getKey() . "\0" . $frame->getEntryClass()->getName() . "\0" . ($frame->isForeign() ? 'f' : 'o');
		if (isset($this->origins[$key])) {
			return $this->origins[$key];
		}

		$stmts = $node instanceof ArrowFunction ? [$node->expr] : ($node->stmts ?? []);
		$templates = [];
		$engines = [];
		$assigns = BodyNodes::find(
			$stmts,
			static fn (Node $candidate): bool => $candidate instanceof Assign
				&& $candidate->var instanceof Variable
				&& is_string($candidate->var->name),
		);
		foreach ($assigns as $assign) {
			if (!$assign instanceof Assign || !$assign->var instanceof Variable || !is_string($assign->var->name)) {
				continue;
			}

			$name = $assign->var->name;
			if ($this->recognizer->isTrustedCreateTemplateCall(
				$assign->expr,
				$frame->getEntryClass(),
				$frame->getLexicalClass(),
			)) {
				$templates[$name] = self::isCreateTemplateFrame($frame)
					? TemplateTraceState::CREATED
					: self::local($frame, $name);

				continue;
			}

			$identity = $this->originIdentity($assign->expr, $frame);
			if ($identity !== null) {
				$templates[$name] = $identity;
			}
		}

		foreach ($assigns as $assign) {
			if (!$assign instanceof Assign || !$assign->var instanceof Variable || !is_string($assign->var->name)) {
				continue;
			}

			$value = $assign->expr;
			if (
				$value instanceof MethodCall
				&& $value->name instanceof Identifier
				&& strtolower($value->name->toString()) === 'getlatte'
			) {
				$template = $this->receiver($value->var, $frame, ['templates' => $templates, 'engines' => []]);
				if ($template !== null && !$template[1]) {
					$engines[$assign->var->name] = $template[0];
				}

				continue;
			}

			if (!isset($templates[$assign->var->name]) && $this->isEngineValue($value, $frame)) {
				$engines[$assign->var->name] = self::ENGINE_PREFIX . self::local($frame, $assign->var->name);
			}
		}

		return $this->origins[$key] = ['templates' => $templates, 'engines' => $engines];
	}

	// The value an expression of a closure body reads from the frame the closure is written in: a variable it captures
	// by `use`, or any variable of an arrow function that is not its parameter.
	private function captured(string $name, Frame $frame): ?Variable
	{
		$node = $frame->getNode();
		if ($frame->getEnclosing() === null || (!$node instanceof Closure && !$node instanceof ArrowFunction)) {
			return null;
		}

		foreach ($node->params as $param) {
			if ($param->var instanceof Variable && $param->var->name === $name) {
				return null;
			}
		}

		if ($node instanceof ArrowFunction) {
			return new Variable($name);
		}

		foreach ($node->uses as $use) {
			if ($use->var->name === $name) {
				return $this->reassigns($node, $name) ? null : new Variable($name);
			}
		}

		return null;
	}

	// The traced renderer itself: $this of a body the trace runs on it, a parameter bound to it, or the $this of a
	// body entered on it from another object's.
	private function isRenderer(Expr $expr, Frame $frame): bool
	{
		return $this->rendererClass($expr, $frame) !== null;
	}

	// The class of the traced renderer an expression is, read in the body the trace runs on it.
	private function rendererClass(Expr $expr, Frame $frame): ?ClassReflection
	{
		if (!$expr instanceof Variable || !is_string($expr->name)) {
			return null;
		}

		if ($expr->name === 'this') {
			if ($frame->isFree()) {
				return null;
			}

			if (!$frame->isForeign()) {
				return $frame->getEntryClass();
			}

			$bound = $frame->boundThis();

			return $bound === null ? null : $this->rendererClass($bound[0], $bound[1]);
		}

		$captured = $this->captured($expr->name, $frame);
		if ($captured !== null) {
			return $this->rendererClass($captured, $frame->getEnclosing() ?? $frame);
		}

		$node = $frame->getNode();
		if ((!$node instanceof ClassMethod && !$node instanceof Function_) || $this->reassigns($node, $expr->name)) {
			return null;
		}

		$bound = $frame->boundParameter($expr->name);

		return $bound === null ? null : $this->rendererClass($bound[0], $bound[1]);
	}

	// The template objects a value may be or hold: a template or engine, the renderer holding its own template, an
	// array or a choice of such values, or a closure capturing one by reference. `[$this, 'method']` names a method
	// to call, which the trace runs as one an outside caller may call.

	/**
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @return list<string>
	 */
	private function carriers(Expr $expr, Frame $frame, array $origins, int $depth = 0): array
	{
		if ($depth > 8) {
			return [];
		}

		if ($expr instanceof Array_) {
			if (
				count($expr->items) === 2
				&& $expr->items[1]->value instanceof String_
				&& $expr->items[0]->key === null
				&& $this->isRenderer($expr->items[0]->value, $frame)
			) {
				return [];
			}

			$found = [];
			foreach ($expr->items as $item) {
				$found = array_merge($found, $this->carriers($item->value, $frame, $origins, $depth + 1));
			}

			return array_values(array_unique($found));
		}

		if ($expr instanceof Expr\Ternary) {
			return array_values(array_unique(array_merge(
				$expr->if === null ? $this->carriers($expr->cond, $frame, $origins, $depth + 1) : $this->carriers(
					$expr->if,
					$frame,
					$origins,
					$depth + 1,
				),
				$this->carriers($expr->else, $frame, $origins, $depth + 1),
			)));
		}

		if ($expr instanceof BinaryOp\Coalesce) {
			return array_values(array_unique(array_merge(
				$this->carriers($expr->left, $frame, $origins, $depth + 1),
				$this->carriers($expr->right, $frame, $origins, $depth + 1),
			)));
		}

		if ($expr instanceof Expr\Match_) {
			$found = [];
			foreach ($expr->arms as $arm) {
				$found = array_merge($found, $this->carriers($arm->body, $frame, $origins, $depth + 1));
			}

			return array_values(array_unique($found));
		}

		if ($expr instanceof Assign || $expr instanceof Expr\AssignRef) {
			return $this->carriers($expr->expr, $frame, $origins, $depth + 1);
		}

		if ($expr instanceof Closure) {
			$found = [];
			foreach ($expr->uses as $use) {
				if ($use->byRef) {
					$found = array_merge($found, $this->carriers($use->var, $frame, $origins, $depth + 1));
				}
			}

			return array_values(array_unique($found));
		}

		if ($this->isRenderer($expr, $frame)) {
			return [TemplateTraceState::OWN];
		}

		$receiver = $this->receiver($expr, $frame, $origins);

		return $receiver === null ? [] : [$receiver[0]];
	}

	public function handsOver(Expr\CallLike $call, Frame $frame): bool
	{
		if ($call instanceof New_ && $this->sentAtOnce($call, $frame)) {
			return false;
		}

		$origins = $this->originsOf($frame, $frame->getNode());
		$values = [];
		if ($call instanceof MethodCall || $call instanceof Expr\NullsafeMethodCall) {
			if (!$this->isDomainCall($call, $frame, $origins)) {
				$values[] = $call->var;
			}
		} elseif ($call instanceof StaticCall && $call->class instanceof Expr) {
			$values[] = $call->class;
		} elseif ($call instanceof Expr\FuncCall && $call->name instanceof Expr) {
			$values[] = $call->name;
		}

		if (!$call->isFirstClassCallable()) {
			foreach ($call->getArgs() as $arg) {
				$values[] = $arg->value;
			}
		}

		foreach ($values as $value) {
			if ($this->carriers($value, $frame, $origins) !== []) {
				return true;
			}
		}

		return false;
	}

	// A method of a template object or its engine whose effect the domain reads off the statement itself, whatever
	// class the receiver is typed with.

	/**
	 * @param MethodCall|Expr\NullsafeMethodCall $call
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 */
	private function isDomainCall(Expr $call, Frame $frame, array $origins): bool
	{
		return $call->name instanceof Identifier
			&& in_array(strtolower($call->name->toString()), TemplateApi::METHODS, true)
			&& $this->receiver($call->var, $frame, $origins) !== null;
	}

	// Every template object a call whose body is not read is handed may have any variable, filter, function and
	// tag afterwards.

	/**
	 * @return list<Effect>
	 */
	public function opaqueEffects(OpaqueCall $opaque, Frame $frame): array
	{
		$origins = $this->originsOf($frame, $frame->getNode());
		$call = $opaque->getCall();
		$identities = [];
		$renderer = false;
		foreach ($opaque->getHanded() as $value) {
			if (
				($call instanceof MethodCall || $call instanceof Expr\NullsafeMethodCall)
				&& $value === $call->var
				&& $this->isDomainCall($call, $frame, $origins)
			) {
				continue;
			}

			if ($this->isRenderer($value, $frame)) {
				$renderer = true;

				continue;
			}

			foreach ($this->carriers($value, $frame, $origins) as $identity) {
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

	// A template object assigned anywhere but to a local the trace tracks as holding it - a property, an array
	// element, another local - is out of the trace's sight from there on.

	/**
	 * @param Assign|Expr\AssignRef $assign
	 * @param array{templates: array<string, string>, engines: array<string, string>} $origins
	 * @return list<Effect>
	 */
	private function escapes(Expr $assign, Frame $frame, array $origins): array
	{
		$var = $assign->var;
		if (
			$var instanceof Variable
			&& is_string($var->name)
			&& (isset($origins['templates'][$var->name]) || isset($origins['engines'][$var->name]))
		) {
			return [];
		}

		if ($this->isRenderer($assign->expr, $frame)) {
			return self::openings([TemplateTraceState::OWN], CallableFact::OPEN_RENDERER_STORED);
		}

		$stored = $this->carriers($assign->expr, $frame, $origins);
		$closure = $assign->expr;
		if ($closure instanceof Closure) {
			foreach ($closure->uses as $use) {
				if (!$use->byRef) {
					$stored = array_merge($stored, $this->carriers($use->var, $frame, $origins));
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
					$stored = array_merge($stored, $this->carriers($variable, $frame, $origins));
				}
			}
		}

		return self::openings(array_values(array_unique($stored)), CallableFact::OPEN_STORED);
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
		$renderer = $this->rendererClass($receiver, $frame);
		if ($renderer !== null) {
			return $renderer;
		}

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
