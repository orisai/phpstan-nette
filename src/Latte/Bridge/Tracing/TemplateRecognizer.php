<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Latte\Runtime\FilterInfo;
use Latte\Runtime\Template as LatteRuntimeTemplate;
use Nette\Application\UI\Template as UiTemplate;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\FilterClosureStub;
use OriPhpstan\Nette\Latte\Bridge\SetFileFact;
use OriPhpstan\Nette\Latte\Bridge\ValueDependencyLog;
use OriPhpstan\Nette\Support\NamedPath;
use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use OriPhpstan\Trace\Support\AbsentSymbols;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\NamedSymbols;
use OriPhpstan\Trace\VendorBoundary;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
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
use function array_key_exists;
use function count;
use function in_array;
use function ltrim;
use function strpos;
use function strtolower;
use function substr;

/**
 * The Latte domain's reading of a summarised statement: which expressions are the template, its engine or a local
 * holding either, what a registration's callable is, what a file argument names; from the AST and reflection alone.
 */
final class TemplateRecognizer
{

	public const CREATE_TEMPLATE_METHOD = 'createTemplate';

	public const GET_TEMPLATE_METHOD = 'getTemplate';

	public const TEMPLATE_PROPERTY = 'template';

	private ReflectionProvider $reflectionProvider;

	private MethodSummaries $summaries;

	private VendorBoundary $boundary;

	private CallResolver $calls;

	private ?ValueDependencyLog $valueDependencies;

	/** @var array<string, array{type: Type, declared: Type, declaringClass: ClassReflection}|null> */
	private array $propertySurfaces = [];

	/** @var array<string, array{type: Type, declared: Type, declaringClass: ClassReflection}|null> */
	private array $returnSurfaces = [];

	private FileReplacement $replacement;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		VendorBoundary $boundary,
		CallResolver $calls,
		?ValueDependencyLog $valueDependencies,
		?FileReplacement $replacement = null
	)
	{
		$this->replacement = $replacement ?? new FileReplacement();
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
		$this->boundary = $boundary;
		$this->calls = $calls;
		$this->valueDependencies = $valueDependencies;
	}

	/**
	 * Whether the class exists; the facts depend on one that does not staying absent.
	 */
	public function hasClass(string $className): bool
	{
		if ($this->reflectionProvider->hasClass($className)) {
			return true;
		}

		if ($this->valueDependencies !== null) {
			$this->valueDependencies->record([AbsentSymbols::dependencyOn(NamedSymbols::Class_ . ' ' . $className)]);
		}

		return false;
	}

	public function templatePropertyType(ClassReflection $classReflection): ?Type
	{
		$surface = $this->templatePropertySurface($classReflection);

		return $surface === null ? null : $surface['type'];
	}

	/**
	 * @return array{type: Type, declared: Type, declaringClass: ClassReflection}|null the declared type as the PHPDoc writes it, a class the native type does not allow too
	 */
	public function templatePropertySurface(ClassReflection $classReflection): ?array
	{
		$key = $classReflection->getCacheKey();
		if (!array_key_exists($key, $this->propertySurfaces)) {
			$this->propertySurfaces[$key] = $this->declaredTemplateProperty($classReflection);
		}

		return $this->propertySurfaces[$key];
	}

	/**
	 * @return array{type: Type, declared: Type, declaringClass: ClassReflection}|null
	 */
	private function declaredTemplateProperty(ClassReflection $class): ?array
	{
		$resolvedPhpDoc = $class->getResolvedPhpDoc();
		if ($resolvedPhpDoc !== null) {
			$tag = $resolvedPhpDoc->getPropertyTags()[self::TEMPLATE_PROPERTY] ?? null;
			if ($tag !== null) {
				$type = $tag->getReadableType() ?? $tag->getWritableType();
				if ($type !== null) {
					return ['type' => $type, 'declared' => $type, 'declaringClass' => $class];
				}
			}
		}

		if ($class->hasNativeProperty(self::TEMPLATE_PROPERTY)) {
			$property = $class->getNativeProperty(self::TEMPLATE_PROPERTY);

			return [
				'type' => $property->getReadableType(),
				'declared' => $property->getPhpDocType(),
				'declaringClass' => $property->getDeclaringClass(),
			];
		}

		$parent = $class->getParentClass();

		return $parent === null ? null : $this->templatePropertySurface($parent);
	}

	/**
	 * @return array{type: Type, declared: Type, declaringClass: ClassReflection}|null
	 */
	public function methodReturnSurface(ClassReflection $owner, string $method): ?array
	{
		$key = $owner->getCacheKey() . '::' . strtolower($method);
		if (!array_key_exists($key, $this->returnSurfaces)) {
			$reflection = $owner->hasNativeMethod($method) ? $owner->getNativeMethod($method) : null;
			$this->returnSurfaces[$key] = $reflection === null ? null : [
				'type' => $reflection->getVariants()[0]->getReturnType(),
				'declared' => $reflection->getVariants()[0]->getPhpDocReturnType(),
				'declaringClass' => $reflection->getDeclaringClass(),
			];
		}

		return $this->returnSurfaces[$key];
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
			// Never by name alone: a `$template` property of another type (a mailer's) is no origin.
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

	/**
	 * Whether a call of the method is trusted to return a template: the receiver class's own method of the name has a
	 * template return type, whatever form the call takes (`$this->`, `self::`, `parent::`, a class name).
	 */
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
			|| $expr->isPartialFunctionApplication()
		) {
			return false;
		}

		$name = $expr->name->toString();
		$receiver = $expr instanceof MethodCall
			? $this->classOfReceiverExpr($expr->var, $entryClass, $declaringClass)
			: $this->staticCallReceiverClass($expr, $entryClass, $declaringClass);
		if ($receiver === null) {
			return false;
		}

		if ($name !== $methodName) {
			$native = $receiver->getNativeReflection();
			if (
				!$native->hasMethod($name)
				|| strtolower(CallResolver::bodyName($native->getMethod($name))) !== strtolower($methodName)
			) {
				return false;
			}
		}

		return $this->isTemplateIshType($this->methodReturnType($receiver, $name));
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

		if ($expr instanceof FuncCall && $expr->isPartialFunctionApplication()) {
			return $expr->name instanceof Name
				? $this->functionFilterTarget(
					$expr->name->toString(),
					$readSet,
				)
				: $untyped;
		}

		if ($expr instanceof StaticCall && $expr->isPartialFunctionApplication()) {
			$className = $expr->class instanceof Name
				? $this->callableClassName(new ClassConstFetch($expr->class, 'class'), $entryClass, $declaringClass)
				: null;

			return $className === null || !$expr->name instanceof Identifier
				? $untyped
				: $this->methodFilterTarget($className, $expr->name->toString(), true, $readSet);
		}

		if ($expr instanceof MethodCall && $expr->isPartialFunctionApplication()) {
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
			? $this->summaries->methodNode(
				$file,
				$line,
				CallResolver::bodyName($native),
				$native->getDeclaringClass()->getName(),
			)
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
	 * The declaration a `Class::method` target runs, `file:line`: a trait method is one declaration for every class
	 * using it.
	 */
	public function methodBody(string $target): string
	{
		$pos = strpos($target, '::');
		$className = $pos === false ? '' : substr($target, 0, $pos);
		if ($pos === false || !$this->hasClass($className)) {
			return ''; // @codeCoverageIgnore a method filter target names an existing class
		}

		$native = $this->reflectionProvider->getClass($className)->getNativeReflection();
		$methodName = substr($target, $pos + 2);
		if (!$native->hasMethod($methodName)) {
			return ''; // @codeCoverageIgnore a method filter target names a native method of its class
		}

		$method = $native->getMethod($methodName);
		$file = $method->getFileName();
		$line = $method->getStartLine();

		return $file === false || $line === false ? '' : $file . ':' . $line;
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

		// A convention path is a call on `$this` with no outside input; a getter of any other receiver is opaque.
		if ($argExpr instanceof MethodCall && $argExpr->var instanceof Variable && $argExpr->var->name === 'this') {
			return [
				'kind' => SetFileFact::KIND_CONVENTION,
				'path' => null,
				'conventionMethod' => $argExpr->name instanceof Identifier ? $argExpr->name->toString() : null,
			];
		}

		return ['kind' => SetFileFact::KIND_OPAQUE, 'path' => null, 'conventionMethod' => null];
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
	 * The type of an expression by reflection alone, no scope.
	 *
	 * @return Type|null null for any other shape, which the caller widens to `mixed`
	 */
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

	/**
	 * The class a receiver expression is of, for typing an assigned value; it never drives call-following or the read
	 * set.
	 */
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

	/**
	 * The literal path an expression names.
	 *
	 * @param string $file the file the code is written in, which `__DIR__` resolves to, never the entry class's file
	 */
	public function resolveLiteralPath(Expr $expr, string $file): ?string
	{
		$literal = $this->resolveLiteralStringPart($expr, $file);
		if ($literal === null) {
			return null;
		}

		// A missing target is still a literal path, never an opaque argument.
		return NamedPath::real($literal) ?? $literal;
	}

	public function resolveLiteralStringPart(Expr $expr, string $file): ?string
	{
		if ($expr instanceof String_) {
			return $expr->value;
		}

		if ($expr instanceof Dir) {
			return $this->replacement->directoryOf($file);
		}

		if ($expr instanceof Concat) {
			$left = $this->resolveLiteralStringPart($expr->left, $file);
			$right = $this->resolveLiteralStringPart($expr->right, $file);

			return $left === null || $right === null ? null : $left . $right;
		}

		return null;
	}

}
