<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use PhpParser\Node;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\BetterReflection\NodeCompiler\Exception\UnableToCompileNode;
use PHPStan\BetterReflection\Reflector\Exception\IdentifierNotFound;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use function is_array;

/**
 * The value of a class constant as PHP computes it, none where it holds an enum case: computing that one would load
 * the enum.
 */
final class ConstantValues
{

	private ReflectionProvider $reflectionProvider;

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @return mixed null where there is no such constant or its value is not known
	 */
	public function of(ClassReflection $class, string $name)
	{
		$visited = [];
		if (!$class->hasConstant($name) || $this->holdsEnumCase($class, $name, $visited)) {
			return null;
		}

		try {
			return $class->getNativeReflection()->getConstant($name);
		} catch (IdentifierNotFound | UnableToCompileNode $e) {
			return null; // The value names a class or a constant that does not exist.
		}
	}

	/**
	 * @param array<string, true> $visited
	 */
	private function holdsEnumCase(ClassReflection $class, string $name, array &$visited): bool
	{
		// ClassReflection::isEnum() knows no enum where PHPStan runs on PHP 7.
		$constant = $class->getNativeReflection()->getReflectionConstant($name);
		if ($constant !== false && $constant->isEnumCase()) {
			return true;
		}

		$key = $class->getName() . '::' . $name;
		if (isset($visited[$key]) || !$class->hasConstant($name)) {
			return false;
		}

		$visited[$key] = true;
		$constant = $class->getConstant($name);

		return $this->namesEnumCase($constant->getValueExpr(), $constant->getDeclaringClass(), $visited);
	}

	/**
	 * @param array<string, true> $visited
	 */
	private function namesEnumCase(Node $node, ClassReflection $class, array &$visited): bool
	{
		// `Kind::A->value` is read off the declaration.
		if ($node instanceof PropertyFetch && $node->var instanceof ClassConstFetch) {
			return false;
		}

		if ($node instanceof ClassConstFetch && $node->class instanceof Name && $node->name instanceof Identifier) {
			$named = $this->named($node->class, $class);

			return $named !== null && $this->holdsEnumCase($named, $node->name->toString(), $visited);
		}

		foreach ($node->getSubNodeNames() as $property) {
			$children = $node->$property; // @phpstan-ignore property.dynamicName
			foreach (is_array($children) ? $children : [$children] as $child) {
				if ($child instanceof Node && $this->namesEnumCase($child, $class, $visited)) {
					return true;
				}
			}
		}

		return false;
	}

	private function named(Name $name, ClassReflection $class): ?ClassReflection
	{
		switch ($name->toLowerString()) {
			case 'self':
			case 'static':
				return $class;
			case 'parent':
				return $class->getParentClass();
			default:
				return $this->reflectionProvider->hasClass($name->toString())
					? $this->reflectionProvider->getClass($name->toString())
					: null;
		}
	}

}
