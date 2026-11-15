<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Latte\Runtime\FilterInfo;
use Latte\Runtime\Template as LatteRuntimeTemplate;
use Nette\Application\UI\Template as UiTemplate;
use OriPhpstan\Nette\Latte\Bridge\AbsentClassLog;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\FilterClosureStub;
use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\SetFileFact;
use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\MagicConst\Dir;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use function count;
use function dirname;
use function in_array;
use function is_string;
use function ltrim;
use function realpath;
use function strpos;
use function strtolower;
use function substr;

// The Latte domain's reading of a summarised statement: which expressions are the template, its engine or a
// local holding either, what a registration's callable is, what a setFile() or render() argument names. Every
// answer comes from the AST and reflection, so it is the same whichever scope asks.
final class TemplateRecognizer
{

	public const CREATE_TEMPLATE_METHOD = 'createTemplate';

	public const GET_TEMPLATE_METHOD = 'getTemplate';

	private const RENDER_METHODS = ['render', 'rendertostring'];

	private const GET_LATTE_METHOD = 'getlatte';

	public const TEMPLATE_PROPERTY = 'template';

	private const SET_VIEW_METHOD = 'setView';

	private const CHANGE_ACTION_METHOD = 'changeAction';

	private const SWITCH_METHOD = 'switch';

	// Nette form events firing inside the signal-processing window (between action and
	// beforeRender), whichever method wires them.
	private const SIGNAL_EVENT_PROPERTIES = ['onSuccess', 'onSubmit', 'onError', 'onValidate', 'onClick'];

	private ReflectionProvider $reflectionProvider;

	private MethodSummaries $summaries;

	private VendorBoundary $boundary;

	private CallResolver $calls;

	private ?AbsentClassLog $absentClassLog;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		VendorBoundary $boundary,
		CallResolver $calls,
		?AbsentClassLog $absentClassLog
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
		$this->boundary = $boundary;
		$this->calls = $calls;
		$this->absentClassLog = $absentClassLog;
	}

	// The facts bake in every answer that a class does not exist; a cached envelope is only as fresh
	// as those answers.
	public function hasClass(string $className): bool
	{
		if ($this->reflectionProvider->hasClass($className)) {
			return true;
		}

		if ($this->absentClassLog !== null) {
			$this->absentClassLog->record($className);
		}

		return false;
	}

	public function templatePropertyType(ClassReflection $classReflection): ?Type
	{
		$surface = $this->templatePropertySurface($classReflection);

		return $surface === null ? null : $surface['type'];
	}

	/**
	 * @return array{type: Type, declaringClass: ClassReflection}|null
	 */
	public function templatePropertySurface(ClassReflection $classReflection): ?array
	{
		$class = $classReflection;
		while ($class !== null) {
			$resolvedPhpDoc = $class->getResolvedPhpDoc();
			if ($resolvedPhpDoc !== null) {
				$tag = $resolvedPhpDoc->getPropertyTags()[self::TEMPLATE_PROPERTY] ?? null;
				if ($tag !== null) {
					$type = $tag->getReadableType() ?? $tag->getWritableType();
					if ($type !== null) {
						return ['type' => $type, 'declaringClass' => $class];
					}
				}
			}

			if ($class->hasNativeProperty(self::TEMPLATE_PROPERTY)) {
				$property = $class->getNativeProperty(self::TEMPLATE_PROPERTY);

				return ['type' => $property->getReadableType(), 'declaringClass' => $property->getDeclaringClass()];
			}

			$class = $class->getParentClass();
		}

		return null;
	}

	/**
	 * @return array{type: Type, declaringClass: ClassReflection}|null
	 */
	public function methodReturnSurface(ClassReflection $owner, string $method): ?array
	{
		if (!$owner->hasNativeMethod($method)) {
			return null;
		}

		$reflection = $owner->getNativeMethod($method);

		return [
			'type' => $reflection->getVariants()[0]->getReturnType(),
			'declaringClass' => $reflection->getDeclaringClass(),
		];
	}

	public function isTemplateIshType(?Type $type): bool
	{
		if ($type === null) {
			return false;
		}

		foreach ($type->getObjectClassNames() as $className) {
			if (!$this->hasClass($className)) {
				continue;
			}

			$class = $this->reflectionProvider->getClass($className);
			if ($class->is(UiTemplate::class) || $class->is(LatteRuntimeTemplate::class)) {
				return true;
			}
		}

		return false;
	}

	public function isTemplateOrigin(Expr $expr, ClassReflection $entryClass, ClassReflection $declaringClass): bool
	{
		if (
			$expr instanceof PropertyFetch
			&& $expr->var instanceof Variable
			&& $expr->var->name === 'this'
			&& $expr->name instanceof Identifier
			&& $expr->name->toString() === self::TEMPLATE_PROPERTY
		) {
			// Never trusted by name alone: a $template property on a class whose declared type is
			// not Template-ish (a mailer service reusing the name) must not count as an origin.
			return $this->isTemplateIshType($this->templatePropertyType($entryClass));
		}

		return $this->isTrustedCreateTemplateCall($expr, $entryClass, $declaringClass)
			|| $this->isTrustedTemplateReturningCall($expr, self::GET_TEMPLATE_METHOD, $entryClass, $declaringClass);
	}

	public function isTrustedCreateTemplateCall(
		Expr $expr,
		ClassReflection $entryClass,
		ClassReflection $declaringClass
	): bool
	{
		return $this->isTrustedTemplateReturningCall($expr, self::CREATE_TEMPLATE_METHOD, $entryClass, $declaringClass);
	}

	// The one shared trust boundary every receiver-filtered domain (assignments, setFile, render)
	// consumes as-is: a createTemplate()/getTemplate() call is trusted if and only if the receiver
	// class's own method has a Template-ish return type - one uniform rule across ->, self::,
	// parent::, static:: and explicit-FQCN forms, $this-> included (no name-only shortcut: an
	// entry class whose own createTemplate()/getTemplate() returns a non-template is rejected the
	// same as an unrelated service receiver would be). No caller may widen this - only
	// isTemplateOrigin() itself may grow it.
	public function isTrustedTemplateReturningCall(
		Expr $expr,
		string $methodName,
		ClassReflection $entryClass,
		ClassReflection $declaringClass
	): bool
	{
		if (
			(!$expr instanceof MethodCall && !$expr instanceof StaticCall)
			|| !$expr->name instanceof Identifier
			|| $expr->name->toString() !== $methodName
		) {
			return false;
		}

		$receiver = $expr instanceof MethodCall
			? $this->classOfReceiverExpr($expr->var, $entryClass, $declaringClass)
			: $this->staticCallReceiverClass($expr, $entryClass, $declaringClass);

		return $receiver !== null
			&& $this->isTemplateIshType($this->methodReturnType($receiver, $methodName));
	}

	public function staticCallReceiverClass(
		StaticCall $call,
		ClassReflection $entryClass,
		ClassReflection $declaringClass
	): ?ClassReflection
	{
		$receiver = $this->calls->receiverClass($call, $entryClass, $declaringClass);
		if ($receiver !== null) {
			return $receiver;
		}

		if (!$call->class instanceof Name) {
			return null;
		}

		$className = $call->class->toString();
		if (in_array(strtolower($className), ['self', 'parent', 'static'], true)) {
			return null;
		}

		$fqcn = ltrim($className, '\\');

		return $this->hasClass($fqcn) ? $this->reflectionProvider->getClass($fqcn) : null;
	}

	/**
	 * @return array<string, true>
	 */
	public function templateProvenancedLocals(
		ClassMethod $method,
		ClassReflection $entryClass,
		ClassReflection $declaringClass
	): array
	{
		$templateLocals = [];
		if ($method->stmts === null) {
			return $templateLocals;
		}

		foreach ((new NodeFinder())->findInstanceOf($method->stmts, Assign::class) as $assign) {
			if (
				$assign->var instanceof Variable
				&& is_string($assign->var->name)
				&& $this->isTemplateOrigin($assign->expr, $entryClass, $declaringClass)
			) {
				$templateLocals[$assign->var->name] = true;
			}
		}

		return $templateLocals;
	}

	/**
	 * @param array<string, true> $templateLocals
	 */
	public function isTemplateReceiver(
		Expr $expr,
		ClassReflection $entryClass,
		ClassReflection $declaringClass,
		array $templateLocals
	): bool
	{
		return $this->isTemplateOrigin($expr, $entryClass, $declaringClass)
			|| $this->isProvenancedLocal($expr, $templateLocals);
	}

	/**
	 * @param array<string, true> $templateLocals
	 */
	public function isProvenancedLocal(Expr $expr, array $templateLocals): bool
	{
		return $expr instanceof Variable && is_string($expr->name) && isset($templateLocals[$expr->name]);
	}

	/**
	 * @param array<string, true> $templateLocals
	 * @return array<string, true>
	 */
	public function engineProvenancedLocals(
		ClassMethod $method,
		ClassReflection $entryClass,
		ClassReflection $declaringClass,
		array $templateLocals
	): array
	{
		$engineLocals = [];
		if ($method->stmts === null) {
			return $engineLocals;
		}

		foreach ((new NodeFinder())->findInstanceOf($method->stmts, Assign::class) as $assign) {
			if (
				$assign->var instanceof Variable
				&& is_string($assign->var->name)
				&& $this->isTemplateEngineOf($assign->expr, $entryClass, $declaringClass, $templateLocals)
			) {
				$engineLocals[$assign->var->name] = true;
			}
		}

		return $engineLocals;
	}

	/**
	 * @param array<string, true> $templateLocals
	 */
	public function isTemplateEngineOf(
		Expr $expr,
		ClassReflection $entryClass,
		ClassReflection $declaringClass,
		array $templateLocals
	): bool
	{
		return $expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === self::GET_LATTE_METHOD
			&& $this->isTemplateReceiver($expr->var, $entryClass, $declaringClass, $templateLocals);
	}

	/**
	 * @param array<Node> $args
	 */
	public static function argValue(array $args, int $position, string $name): ?Expr
	{
		foreach ($args as $index => $arg) {
			if (!$arg instanceof Arg || $arg->unpack) {
				return null;
			}

			if ($arg->name !== null ? $arg->name->toString() === $name : $index === $position) {
				return $arg->value;
			}
		}

		return null;
	}

	/**
	 * @param list<string> $readSet
	 * @return array{CallableFact::KIND_*, string, bool}
	 */
	public function classifyFilterCallable(
		?Expr $expr,
		ClassReflection $entryClass,
		ClassReflection $declaringClass,
		array &$readSet
	): array
	{
		$untyped = [CallableFact::KIND_UNTYPED, '', false];

		if ($expr instanceof Closure || $expr instanceof ArrowFunction) {
			return self::stubTarget(FilterClosureStub::of($expr, $declaringClass, $this->reflectionProvider));
		}

		if ($expr instanceof Array_) {
			$parts = self::callableArrayParts($expr);
			if ($parts === null) {
				return $untyped;
			}

			[$receiver, $method] = $parts;
			if ($receiver instanceof ClassConstFetch || $receiver instanceof String_) {
				$className = $this->callableClassName($receiver, $entryClass, $declaringClass);

				return $className === null
					? $untyped
					: $this->methodFilterTarget($className, $method, true, $readSet);
			}

			$class = $this->classOfReceiverExpr($receiver, $entryClass, $declaringClass);

			return $class === null ? $untyped : $this->methodFilterTarget($class->getName(), $method, false, $readSet);
		}

		if ($expr instanceof String_) {
			$pos = strpos($expr->value, '::');

			return $pos === false
				? $this->functionFilterTarget($expr->value, $readSet)
				: $this->methodFilterTarget(
					ltrim(substr($expr->value, 0, $pos), '\\'),
					substr($expr->value, $pos + 2),
					true,
					$readSet,
				);
		}

		if ($expr instanceof FuncCall && $expr->isFirstClassCallable()) {
			return $expr->name instanceof Name
				? $this->functionFilterTarget(
					$expr->name->toString(),
					$readSet,
				)
				: $untyped;
		}

		if ($expr instanceof StaticCall && $expr->isFirstClassCallable()) {
			$className = $expr->class instanceof Name
				? $this->callableClassName(new ClassConstFetch($expr->class, 'class'), $entryClass, $declaringClass)
				: null;

			return $className === null || !$expr->name instanceof Identifier
				? $untyped
				: $this->methodFilterTarget($className, $expr->name->toString(), true, $readSet);
		}

		if ($expr instanceof MethodCall && $expr->isFirstClassCallable()) {
			$class = $this->classOfReceiverExpr($expr->var, $entryClass, $declaringClass);

			return $class === null || !$expr->name instanceof Identifier
				? $untyped
				: $this->methodFilterTarget($class->getName(), $expr->name->toString(), false, $readSet);
		}

		$invokable = $expr === null ? null : $this->classOfReceiverExpr($expr, $entryClass, $declaringClass);

		return $invokable !== null && $invokable->hasNativeMethod('__invoke')
			? $this->methodFilterTarget($invokable->getName(), '__invoke', false, $readSet)
			: $untyped;
	}

	/**
	 * @return array{Expr, string}|null
	 */
	public static function callableArrayParts(Array_ $array): ?array
	{
		$values = [];
		foreach ($array->items as $item) {
			if ($item->key !== null || $item->byRef || $item->unpack) {
				return null;
			}

			$values[] = $item->value;
		}

		if (count($values) !== 2 || !$values[1] instanceof String_) {
			return null;
		}

		return [$values[0], $values[1]->value];
	}

	/**
	 * @param ClassConstFetch|String_ $expr
	 */
	public function callableClassName(
		Expr $expr,
		ClassReflection $entryClass,
		ClassReflection $declaringClass
	): ?string
	{
		if ($expr instanceof String_) {
			$className = ltrim($expr->value, '\\');
		} elseif (
			$expr->class instanceof Name
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === 'class'
		) {
			$name = $expr->class->toString();
			$lower = strtolower($name);
			if ($lower === 'static') {
				$className = $entryClass->getName();
			} elseif ($lower === 'self') {
				$className = $declaringClass->getName();
			} elseif ($lower === 'parent') {
				$parent = $declaringClass->getParentClass();
				$className = $parent === null ? null : $parent->getName();
			} else {
				$className = ltrim($name, '\\');
			}
		} else {
			return null;
		}

		return $className !== null && $this->hasClass($className) ? $className : null;
	}

	/**
	 * @param list<string> $readSet
	 * @return array{CallableFact::KIND_*, string, bool}
	 */
	public function methodFilterTarget(string $className, string $methodName, bool $staticForm, array &$readSet): array
	{
		$untyped = [CallableFact::KIND_UNTYPED, '', false];
		if (!$this->hasClass($className)) {
			return $untyped;
		}

		$class = $this->reflectionProvider->getClass($className);
		if (!$class->hasNativeMethod($methodName)) {
			return $untyped;
		}

		$method = $class->getNativeMethod($methodName);
		$native = $class->getNativeReflection()->getMethod($methodName);
		$file = $native->getFileName();
		if ($file !== false && !in_array($file, $readSet, true)) {
			$readSet[] = $file;
		}

		if ($staticForm && !$method->isStatic()) {
			return $untyped;
		}

		$parameters = $method->getVariants()[0]->getParameters();
		$contentAware = $parameters !== []
			&& $parameters[0]->getNativeType()->getObjectClassNames() === [FilterInfo::class];

		if ($method->isPublic()) {
			return [
				$method->isStatic() ? CallableFact::KIND_STATIC : CallableFact::KIND_INSTANCE,
				$class->getName() . '::' . $method->getName(),
				$contentAware,
			];
		}

		$line = $native->getStartLine();
		$node = $file !== false && $line !== false && $this->boundary->isFirstParty($file)
			? $this->summaries->methodNodesByLine($file)[$line] ?? null
			: null;
		$declaringName = $method->getDeclaringClass()->getName();
		$declaring = $this->hasClass($declaringName) ? $this->reflectionProvider->getClass($declaringName) : $class;

		return $node === null
			? $untyped
			: self::stubTarget(
				FilterClosureStub::of($node, $declaring, $this->reflectionProvider),
			);
	}

	/**
	 * @param list<string> $readSet
	 * @return array{CallableFact::KIND_*, string, bool}
	 */
	public function functionFilterTarget(string $functionName, array &$readSet): array
	{
		$name = new FullyQualified(ltrim($functionName, '\\'));
		if (!$this->reflectionProvider->hasFunction($name, null)) {
			return [CallableFact::KIND_UNTYPED, '', false];
		}

		$function = $this->reflectionProvider->getFunction($name, null);
		$file = $function->getFileName();
		if ($file !== null && !in_array($file, $readSet, true)) {
			$readSet[] = $file;
		}

		$parameters = $function->getVariants()[0]->getParameters();
		$contentAware = $parameters !== []
			&& $parameters[0]->getNativeType()->getObjectClassNames() === [FilterInfo::class];

		return [CallableFact::KIND_FUNCTION, $function->getName(), $contentAware];
	}

	/**
	 * @param array{string, bool}|null $stub
	 * @return array{CallableFact::KIND_*, string, bool}
	 */
	public static function stubTarget(?array $stub): array
	{
		return $stub === null
			? [CallableFact::KIND_UNTYPED, '', false]
			: [CallableFact::KIND_STUB, $stub[0], $stub[1]];
	}

	/**
	 * @return array{kind: SetFileFact::KIND_*, path: string|null, conventionMethod: string|null}
	 */
	public function classifySetFileArg(?Expr $argExpr, string $file): array
	{
		if ($argExpr === null) {
			return ['kind' => SetFileFact::KIND_OPAQUE, 'path' => null, 'conventionMethod' => null];
		}

		$literalPath = $this->resolveLiteralPath($argExpr, $file);
		if ($literalPath !== null) {
			return ['kind' => SetFileFact::KIND_LITERAL, 'path' => $literalPath, 'conventionMethod' => null];
		}

		// Convention-derivable: every known real convention-derivable site
		// (getTemplateFilePath()) is a zero-external-input call on the class's own $this -
		// a variable or a getter on any other receiver is opaque, since its value cannot be
		// derived from this call site alone. Deliberately NOT isTemplateOrigin()/the receiver-type
		// filter reused - this asks "is the ARGUMENT a self-derived call", not "is the RECEIVER a
		// template", a different (narrower) question that happens to look structurally similar.
		if ($argExpr instanceof MethodCall && $argExpr->var instanceof Variable && $argExpr->var->name === 'this') {
			return [
				'kind' => SetFileFact::KIND_CONVENTION,
				'path' => null,
				'conventionMethod' => $argExpr->name instanceof Identifier ? $argExpr->name->toString() : null,
			];
		}

		return ['kind' => SetFileFact::KIND_OPAQUE, 'path' => null, 'conventionMethod' => null];
	}

	// $template->render(...) or ->renderToString(...) as a statement, an assigned value or a returned
	// one, on the same receivers setFile() and the template's variables are read on.

	/**
	 * @param array<string, true> $templateLocals
	 */
	public function templateRenderCallOf(
		Stmt $stmt,
		ClassReflection $entryClass,
		ClassReflection $declaringClass,
		array $templateLocals
	): ?MethodCall
	{
		if ($stmt instanceof Expression) {
			$expr = $stmt->expr instanceof Assign ? $stmt->expr->expr : $stmt->expr;
		} elseif ($stmt instanceof Return_) {
			$expr = $stmt->expr;
		} else {
			return null;
		}

		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| !in_array(strtolower($expr->name->toString()), self::RENDER_METHODS, true)
			|| !$this->isTemplateReceiver($expr->var, $entryClass, $declaringClass, $templateLocals)
		) {
			return null;
		}

		return $expr;
	}

	/**
	 * @param array<Node> $args
	 */
	public function firstArgValue(array $args): ?Expr
	{
		$first = $args[0] ?? null;

		return $first instanceof Arg ? $first->value : null;
	}

	/**
	 * @return array{kind: MutationFact::KIND_SET_VIEW|MutationFact::KIND_SET_ACTION|MutationFact::KIND_SWITCH, argument: string|null, line: int}|null
	 */
	public function viewMutationOfStmt(Stmt $stmt): ?array
	{
		if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall) {
			return null;
		}

		$call = $stmt->expr;
		if (
			!$call->var instanceof Variable
			|| $call->var->name !== 'this'
			|| !$call->name instanceof Identifier
		) {
			return null;
		}

		$name = $call->name->toString();
		if ($name === self::SET_VIEW_METHOD) {
			$kind = MutationFact::KIND_SET_VIEW;
		} elseif ($name === self::CHANGE_ACTION_METHOD) {
			$kind = MutationFact::KIND_SET_ACTION;
		} elseif ($name === self::SWITCH_METHOD) {
			$kind = MutationFact::KIND_SWITCH;
		} else {
			return null;
		}

		$argExpr = $this->firstArgValue($call->args);

		return [
			'kind' => $kind,
			'argument' => $argExpr instanceof String_ ? $argExpr->value : null,
			'line' => $stmt->getStartLine(),
		];
	}

	/**
	 * @return array{target: string|null, closure: Closure|ArrowFunction|null}|null
	 */
	public static function signalWiringOfStmt(Stmt $stmt): ?array
	{
		if (!$stmt instanceof Expression || !$stmt->expr instanceof Assign) {
			return null;
		}

		$assign = $stmt->expr;
		$target = $assign->var;
		if (!$target instanceof ArrayDimFetch || $target->dim !== null) {
			return null;
		}

		if (
			!$target->var instanceof PropertyFetch
			|| !$target->var->name instanceof Identifier
			|| !in_array($target->var->name->toString(), self::SIGNAL_EVENT_PROPERTIES, true)
		) {
			return null;
		}

		$handler = $assign->expr;
		if ($handler instanceof Closure || $handler instanceof ArrowFunction) {
			return ['target' => null, 'closure' => $handler];
		}

		if ($handler instanceof Array_ && count($handler->items) === 2) {
			[$object, $methodName] = $handler->items;
			if (
				$object->value instanceof Variable
				&& $object->value->name === 'this'
				&& $methodName->value instanceof String_
			) {
				return ['target' => $methodName->value->value, 'closure' => null];
			}
		}

		return null;
	}

	// Reflection only, no Scope. Anything outside these shapes resolves to null, which the
	// caller widens to `mixed` - the OPEN-discipline fallback for unwalkable shapes.
	public function typeOfExpr(Expr $expr, ClassReflection $entryClass, ClassReflection $declaringClass): ?Type
	{
		$literal = $this->literalType($expr);
		if ($literal !== null) {
			return $literal;
		}

		if ($expr instanceof New_ && $expr->class instanceof Name) {
			$fqcn = ltrim($expr->class->toString(), '\\');

			return $this->hasClass($fqcn) ? new ObjectType($fqcn) : null;
		}

		if ($expr instanceof PropertyFetch && $expr->name instanceof Identifier) {
			$owner = $this->classOfReceiverExpr($expr->var, $entryClass, $declaringClass);

			return $owner === null ? null : $this->propertyType($owner, $expr->name->toString());
		}

		if ($expr instanceof StaticCall && $expr->name instanceof Identifier) {
			$receiver = $this->calls->receiverClass($expr, $entryClass, $declaringClass);

			return $receiver === null ? null : $this->methodReturnType($receiver, $expr->name->toString());
		}

		if ($expr instanceof MethodCall && $expr->name instanceof Identifier) {
			$receiver = $this->classOfReceiverExpr($expr->var, $entryClass, $declaringClass);

			return $receiver === null ? null : $this->methodReturnType($receiver, $expr->name->toString());
		}

		return null;
	}

	public function literalType(Expr $expr): ?Type
	{
		if ($expr instanceof String_) {
			return new StringType();
		}

		if ($expr instanceof Int_) {
			return new IntegerType();
		}

		if ($expr instanceof Float_) {
			return new FloatType();
		}

		if ($expr instanceof Array_) {
			return new ArrayType(new MixedType(), new MixedType());
		}

		if ($expr instanceof ConstFetch) {
			$name = strtolower(ltrim($expr->name->toString(), '\\'));
			if ($name === 'true' || $name === 'false') {
				return new BooleanType();
			}

			if ($name === 'null') {
				return new NullType();
			}
		}

		return null;
	}

	// General (non-call-following-bounded) receiver resolution for RHS type extraction - never
	// drives call-following or read-set growth, only answers "what class does this belong to".
	public function classOfReceiverExpr(
		Expr $expr,
		ClassReflection $entryClass,
		ClassReflection $declaringClass
	): ?ClassReflection
	{
		if ($expr instanceof Variable && $expr->name === 'this') {
			return $entryClass;
		}

		$type = $this->typeOfExpr($expr, $entryClass, $declaringClass);

		return $type === null ? null : $this->classReflectionOfType($type);
	}

	public function propertyType(ClassReflection $owner, string $property): ?Type
	{
		$class = $owner;
		while ($class !== null) {
			if ($class->hasNativeProperty($property)) {
				return $class->getNativeProperty($property)->getReadableType();
			}

			$class = $class->getParentClass();
		}

		return null;
	}

	public function methodReturnType(ClassReflection $owner, string $method): ?Type
	{
		if (!$owner->hasNativeMethod($method)) {
			return null;
		}

		return $owner->getNativeMethod($method)->getVariants()[0]->getReturnType();
	}

	public function classReflectionOfType(Type $type): ?ClassReflection
	{
		$classNames = $type->getObjectClassNames();
		if (count($classNames) !== 1) {
			return null;
		}

		return $this->hasClass($classNames[0])
			? $this->reflectionProvider->getClass($classNames[0])
			: null;
	}

	// __DIR__ resolves lexically to the file the code is textually written in, which is $file
	// here (the currently-walked ancestor/helper's own file) - never the entry class's file.
	public function resolveLiteralPath(Expr $expr, string $file): ?string
	{
		$literal = $this->resolveLiteralStringPart($expr, $file);
		if ($literal === null) {
			return null;
		}

		$real = realpath($literal);

		// A target .latte file need not exist for this to still be a genuine static absolute
		// path - falls back to the concatenated (unresolved) value rather than null, so a
		// moved/missing target is never mistaken for an unresolvable (opaque) argument.
		return $real === false ? $literal : $real;
	}

	public function resolveLiteralStringPart(Expr $expr, string $file): ?string
	{
		if ($expr instanceof String_) {
			return $expr->value;
		}

		if ($expr instanceof Dir) {
			$real = realpath($file);

			return $real === false ? null : dirname($real);
		}

		if ($expr instanceof Concat) {
			$left = $this->resolveLiteralStringPart($expr->left, $file);
			$right = $this->resolveLiteralStringPart($expr->right, $file);

			return $left === null || $right === null ? null : $left . $right;
		}

		return null;
	}

}
