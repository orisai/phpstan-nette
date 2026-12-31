<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\Php\PhpMethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\TypeCombinator;
use function count;

/**
 * The function or method a call runs, as the type of its receiver declares it.
 */
final class Callees
{

	private ReflectionProvider $reflectionProvider;

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @return Callee|null null where the analysis cannot tell which one runs
	 */
	public function of(Expr\CallLike $call, Scope $scope): ?Callee
	{
		if ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) {
			$classes = TypeCombinator::removeNull($scope->getType($call->var))->getObjectClassReflections();

			return $call->name instanceof Identifier && count($classes) === 1
				? $this->method($classes[0], $call->name->toString())
				: null;
		}

		return $this->ofNamed($call, $scope->getClassReflection());
	}

	/**
	 * The one a call written in a body runs, without the types of the body.
	 *
	 * @param ClassReflection|null $class the class the body runs on
	 */
	public function ofNamed(Expr\CallLike $call, ?ClassReflection $class): ?Callee
	{
		if ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) {
			return $class !== null
				&& $call->var instanceof Variable
				&& $call->var->name === 'this'
				&& $call->name instanceof Identifier
				? $this->method($class, $call->name->toString())
				: null;
		}

		if ($call instanceof FuncCall) {
			if (!$call->name instanceof Name) {
				return null;
			}

			foreach ([$call->name->getAttribute('namespacedName'), $call->name] as $name) {
				if ($name instanceof Name && $this->reflectionProvider->hasFunction($name, null)) {
					$function = $this->reflectionProvider->getFunction($name, null);

					return new Callee($function->getName(), null, $function->getFileName(), null);
				}
			}

			return null;
		}

		if ($call instanceof New_) {
			$created = $call->class instanceof Name ? $this->named($call->class, $class) : null;

			return $created === null ? null : $this->method($created, '__construct');
		}

		if (
			!$call instanceof StaticCall
			|| !$call->class instanceof Name
			|| !$call->name instanceof Identifier
		) {
			return null;
		}

		$called = $this->named($call->class, $class);

		return $called === null ? null : $this->method($called, $call->name->toString());
	}

	private function named(Name $name, ?ClassReflection $class): ?ClassReflection
	{
		$lower = $name->toLowerString();
		if ($lower === 'self' || $lower === 'static') {
			return $class;
		}

		if ($lower === 'parent') {
			return $class === null ? null : $class->getParentClass();
		}

		return $this->reflectionProvider->hasClass($name->toString())
			? $this->reflectionProvider->getClass($name->toString())
			: null;
	}

	private function method(ClassReflection $class, string $name): ?Callee
	{
		$reflection = $class->getNativeReflection();
		if (!$reflection->hasMethod($name)) {
			return null;
		}

		$method = $reflection->getMethod($name);
		if ($method->isAbstract()) {
			return null;
		}

		$declaring = $method->getDeclaringClass()->getName();
		$file = $method->getFileName();
		if ($class->hasNativeMethod($name)) {
			$native = $class->getNativeMethod($name);
			$trait = $native instanceof PhpMethodReflection ? $native->getDeclaringTrait() : null;
			$declaring = $trait === null ? $declaring : $trait->getName();
		}

		return new Callee($method->getName(), $class, $file === false ? null : $file, $declaring);
	}

}
