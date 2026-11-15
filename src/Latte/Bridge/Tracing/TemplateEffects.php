<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Latte\Engine as LatteEngine;
use Nette\Application\UI\TemplateFactory as UiTemplateFactory;
use OriPhpstan\Nette\Forms\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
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
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Type\ArrayType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use ReflectionProperty;
use function array_values;
use function count;
use function in_array;
use function is_string;
use function preg_match;
use function spl_object_id;
use function strlen;
use function strncmp;
use function strtolower;

// The effects of one statement on the template objects of the Latte domain, for the class a body is composed for.
// A template object is named by where it comes from: the renderer's own template, the one createTemplate() builds
// (inside an override), one a local holds, or one created in place.
/**
 * @phpstan-type Effect array{kind: 'init', identity: string, fromCreate: bool}|array{kind: 'callable', identity: string, type: TemplateRegistry::FILTER|TemplateRegistry::FUNCTION, name: string, fact: CallableFact}|array{kind: 'open', identity: string, type: TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::VARIABLE, reason: CallableFact::OPEN_*}|array{kind: 'setFile', identity: string, path: string|null}|array{kind: 'render', identity: string, hasFile: bool, path: string|null, params: list<array{string, Type, bool}>|null}|array{kind: 'assign', identity: string, name: string, type: Type, part: bool, maybe?: bool}
 */
final class TemplateEffects
{

	private const CALLABLE_NAME_PATTERN = '~^[a-z_][a-z0-9_]*$~i';

	private const RENDER_METHODS = ['render', 'rendertostring'];

	private const VARIABLE_METHODS = ['setparameters', 'add'];

	private const ENGINE_PREFIX = 'engine:';

	private TemplateRecognizer $recognizer;

	private AssignedValueTyper $typer;

	private TemplatePathResolver $paths;

	private CallResolver $calls;

	private MethodSummaries $summaries;

	/** @var array<string, array{templates: array<string, string>, engines: array<string, string>}> */
	private array $origins = [];

	public function __construct(
		TemplateRecognizer $recognizer,
		AssignedValueTyper $typer,
		TemplatePathResolver $paths,
		CallResolver $calls,
		MethodSummaries $summaries
	)
	{
		$this->recognizer = $recognizer;
		$this->typer = $typer;
		$this->paths = $paths;
		$this->calls = $calls;
		$this->summaries = $summaries;
	}

	/**
	 * @param ClassMethod|Closure|ArrowFunction $node
	 * @param list<string> $readSet
	 * @return list<Effect>
	 */
	public function of(Stmt $stmt, Frame $frame, $node, array &$readSet): array
	{
		$origins = $this->originsOf($frame, $node);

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

		if ($stmt instanceof Expression && ($stmt->expr instanceof Assign || $stmt->expr instanceof AssignOp)) {
			$assignment = $this->assignment($stmt->expr, $frame, $origins, $readSet);
			if ($assignment !== null) {
				return [$assignment];
			}
		}

		if ($stmt instanceof Expression && $stmt->expr instanceof Assign) {
			$init = $this->init($stmt->expr, $frame);

			return $init === null ? [] : [$init];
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
		$topLevel = [];
		foreach ($stmts as $stmt) {
			if ($stmt instanceof Expression) {
				$topLevel[spl_object_id($stmt->expr)] = true;
			}
		}

		$initial = null;
		$writes = [];
		foreach ((new NodeFinder())->find(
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
			$bound = $frame->getNode() instanceof ClassMethod ? $frame->boundParameter($name) : null;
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
			if (isset($origins['templates'][$expr->name])) {
				return [$origins['templates'][$expr->name], false];
			}

			return isset($origins['engines'][$expr->name]) ? [$origins['engines'][$expr->name], true] : null;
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
	 * @param ClassMethod|Closure|ArrowFunction $node
	 * @return array{templates: array<string, string>, engines: array<string, string>}
	 */
	private function originsOf(Frame $frame, $node): array
	{
		$key = $frame->getKey() . "\0" . $frame->getEntryClass()->getName();
		if (isset($this->origins[$key])) {
			return $this->origins[$key];
		}

		$stmts = $node instanceof ArrowFunction ? [$node->expr] : ($node->stmts ?? []);
		$templates = [];
		$engines = [];
		$assigns = (new NodeFinder())->find(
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

	private static function isCreateTemplateFrame(Frame $frame): bool
	{
		return strtolower($frame->getMethodName()) === 'createtemplate';
	}

	private static function local(Frame $frame, string $name): string
	{
		return 'local:' . $frame->getKey() . ':' . $name;
	}

}
