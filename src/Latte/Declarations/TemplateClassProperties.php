<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Declarations;

use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use OriPhpstan\Trace\Support\RuntimeClasses;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\DependencyInjection\Container;
use PHPStan\Node\Expr\TypeExpr;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionException;
use ReflectionProperty;
use Throwable;
use function array_key_exists;
use function array_keys;
use function assert;
use function count;
use function in_array;
use function is_string;
use function ltrim;
use function strtolower;

// The variables a template class declares, as a template rendered with it has them (Template::getParameters(): every
// public property, static, inherited and trait ones included, no @property tag), read through PHPStan's reflection
// (owner's ruling of 2026-11-30), so a class only the analysed paths declare is read without an autoloader, and typed
// as PHPStan resolves the property (native and PHPDoc types, the class's own type aliases, generics bound by
// @extends), described as a PHPDoc type of the template's global namespace. Without a container (a unit test building
// a consumer by hand) the class is read the way PHP loads it.
final class TemplateClassProperties
{

	// The template's locals are not the context's variables, so a function reading the calling scope is not typed.
	private const SCOPE_READING_FUNCTIONS = ['compact', 'extract', 'get_defined_vars', 'func_get_args', 'func_get_arg'];

	private ?Container $container;

	private ?ReflectionProvider $reflectionProvider = null;

	private ?TypeStringResolver $typeStringResolver = null;

	/** @var array<string, array<string, string>|null> */
	private array $read = [];

	/** @var array<string, array{type: string, classes: list<string>}|null> */
	private array $returns = [];

	public function __construct(?Container $container)
	{
		$this->container = $container;
	}

	public static function runtime(): self
	{
		return new self(null);
	}

	public function isClass(string $class): bool
	{
		if ($this->container === null) {
			return RuntimeClasses::isClass($class);
		}

		$reflectionProvider = $this->reflectionProvider();

		return $reflectionProvider->hasClass($class) && $reflectionProvider->getClass($class)->isClass();
	}

	/**
	 * @return array<string, string>|null
	 */
	public function of(string $class): ?array
	{
		if (array_key_exists($class, $this->read)) {
			return $this->read[$class];
		}

		if (!$this->isClass($class)) {
			return $this->read[$class] = null;
		}

		if ($this->container === null) {
			try {
				/** @var class-string $class */
				return $this->read[$class] = PropertyTypeResolver::resolveAllPublic($class);
			} catch (ReflectionException $e) {
				return $this->read[$class] = null;
			}
		}

		$reflection = $this->reflectionProvider()->getClass($class);
		$types = [];
		foreach ($reflection->getNativeReflection()->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
			$name = $property->getName();
			$types[$name] = $reflection->hasNativeProperty($name)
				? PhpDocTypeQualifier::qualify(
					ScopeValueTyper::describe(
						$reflection->getNativeProperty($name)->getReadableType(),
						$this->typeStringResolver(),
					),
					ClassNameScope::global(),
				)
				: 'mixed';
		}

		return $this->read[$class] = $types;
	}

	// The declared return type of a public method a template calls, described as a PHPDoc type of the template's global
	// namespace, with the classes it was read from (the receiver's and the declaring one); null for an unknown class
	// or method, a static call of an instance method, a method of several signatures or one whose return depends on
	// its arguments (templates, conditional types). Without a container nothing is known.

	/**
	 * @return array{type: string, classes: list<string>}|null
	 */
	public function methodReturn(string $class, string $method, bool $static): ?array
	{
		$class = ltrim($class, '\\');
		$key = strtolower($class) . '::' . strtolower($method) . ($static ? '::static' : '');
		if (array_key_exists($key, $this->returns)) {
			return $this->returns[$key];
		}

		if ($this->container === null || !$this->reflectionProvider()->hasClass($class)) {
			return $this->returns[$key] = null;
		}

		$reflection = $this->reflectionProvider()->getClass($class);
		if (!$reflection->hasMethod($method)) {
			return $this->returns[$key] = null;
		}

		$methodReflection = $reflection->getMethod($method, new OutOfClassScope());
		$variants = $methodReflection->getVariants();
		if (
			!$methodReflection->isPublic()
			|| ($static && !$methodReflection->isStatic())
			|| count($variants) !== 1
		) {
			return $this->returns[$key] = null;
		}

		$returnType = $variants[0]->getReturnType();
		if ($returnType->hasTemplateOrLateResolvableType()) {
			return $this->returns[$key] = null;
		}

		$classes = [$reflection->getName() => true, $methodReflection->getDeclaringClass()->getName() => true];

		return $this->returns[$key] = [
			'type' => PhpDocTypeQualifier::qualify(
				ScopeValueTyper::describe($returnType, $this->typeStringResolver()),
				ClassNameScope::global(),
			),
			'classes' => array_keys($classes),
		];
	}

	// The type PHPStan gives a call of a PHP function, or an array union, whose arguments read nothing but literals and
	// the given variables (array_merge(), array_filter(), `+`), the variables typed as given, described as a PHPDoc type
	// of the template's global namespace; null for anything else, a project function included (its declaration would be
	// read). Without a container nothing is known.

	/**
	 * @param array<string, string> $vars
	 */
	public function builtinCallType(Expr $expr, array $vars): ?string
	{
		if ($this->container === null || (!$expr instanceof FuncCall && !$expr instanceof Plus)) {
			return null;
		}

		try {
			$typed = $this->typedExpression($expr, $vars);
			if ($typed === null) {
				return null;
			}

			$type = $this->container->getByType(ScopeFactory::class)
				->create(ScopeContext::create('template.latte'))
				->getType($typed);
		} catch (Throwable $e) {
			return null;
		}

		return PhpDocTypeQualifier::qualify(
			ScopeValueTyper::describe($type, $this->typeStringResolver()),
			ClassNameScope::global(),
		);
	}

	// The expression with each variable replaced by its type; null where it reads anything but literals, the variables
	// and calls of PHP functions not reading the calling scope.

	/**
	 * @param array<string, string> $vars
	 */
	private function typedExpression(Expr $expr, array $vars): ?Expr
	{
		if ($expr instanceof Variable) {
			return is_string($expr->name) && isset($vars[$expr->name])
				? new TypeExpr($this->typeStringResolver()->resolve($vars[$expr->name]))
				: null;
		}

		if (
			$expr instanceof Scalar\String_
			|| $expr instanceof Scalar\Int_
			|| $expr instanceof Scalar\Float_
			|| $expr instanceof ConstFetch && in_array($expr->name->toLowerString(), ['true', 'false', 'null'], true)
		) {
			return $expr;
		}

		if ($expr instanceof Plus) {
			$left = $this->typedExpression($expr->left, $vars);
			$right = $this->typedExpression($expr->right, $vars);

			return $left !== null && $right !== null ? new Plus($left, $right) : null;
		}

		if ($expr instanceof Array_) {
			$items = [];
			foreach ($expr->items as $item) {
				$key = $item->key === null ? null : $this->typedExpression($item->key, $vars);
				$value = $this->typedExpression($item->value, $vars);
				if ($item->byRef || $value === null || ($item->key !== null && $key === null)) {
					return null;
				}

				$items[] = new ArrayItem($value, $key, false, [], $item->unpack);
			}

			return new Array_($items);
		}

		if (!$expr instanceof FuncCall || !$expr->name instanceof Name || !$this->isBuiltinFunction($expr->name)) {
			return null;
		}

		$args = [];
		foreach ($expr->args as $arg) {
			$value = $arg instanceof Arg && !$arg->byRef && $arg->name === null
				? $this->typedExpression($arg->value, $vars)
				: null;
			if ($value === null) {
				return null;
			}

			$args[] = new Arg($value, false, $arg->unpack);
		}

		return new FuncCall($expr->name, $args);
	}

	private function isBuiltinFunction(Name $name): bool
	{
		$reflectionProvider = $this->reflectionProvider();

		return !in_array($name->toLowerString(), self::SCOPE_READING_FUNCTIONS, true)
			&& $reflectionProvider->hasFunction($name, null)
			&& $reflectionProvider->getFunction($name, null)->isBuiltin();
	}

	private function typeStringResolver(): TypeStringResolver
	{
		$container = $this->container;
		assert($container !== null);

		return $this->typeStringResolver ??= $container->getByType(TypeStringResolver::class);
	}

	private function reflectionProvider(): ReflectionProvider
	{
		if ($this->reflectionProvider === null) {
			$container = $this->container;
			assert($container !== null);
			$this->reflectionProvider = $container->getByType(ReflectionProvider::class);
		}

		return $this->reflectionProvider;
	}

}
