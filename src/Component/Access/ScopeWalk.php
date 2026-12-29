<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use function implode;
use function in_array;

/**
 * Follows the names of a path by the classes the component tree knows.
 */
final class ScopeWalk
{

	private ComponentScopes $scopes;

	private ComponentChildren $children;

	private ReflectionProvider $reflectionProvider;

	public function __construct(
		ComponentScopes $scopes,
		ComponentChildren $children,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->scopes = $scopes;
		$this->children = $children;
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @param list<string|null> $path
	 * @param Scope $tracker takes the files the classes are read from
	 * @param ClassReflection|null $actor the class of the code acting, null for one of none
	 */
	public function below(
		Position $position,
		array $path,
		Scope $tracker,
		?ClassReflection $actor = null
	): Position
	{
		foreach ($path as $name) {
			$position = $position->down($name);
			foreach ($this->classesAt($position, $tracker) as $class) {
				if ($this->scopes->isScope($class)) {
					$position = $position->enter($class, Positions::isInside($actor, $class));

					break;
				}
			}
		}

		return $position;
	}

	/**
	 * Whether an object of the class creates a component of the other one as its child by a factory.
	 *
	 * @param Scope $tracker takes the files the children are read from
	 */
	public function isParent(ClassReflection $class, ClassReflection $child, Scope $tracker): bool
	{
		if (!$class->is(IContainer::class)) {
			return false;
		}

		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$name = ContainerLazyRead::childNameOfFactory($method->getName());
			if ($name === null || $method->isAbstract()) {
				continue;
			}

			foreach ($this->classesAt((new Position($class, Position::INSIDE))->down($name), $tracker) as $created) {
				if ($created->is($child->getName()) || $child->is($created->getName())) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @param Scope $tracker takes the files they are read from
	 * @return list<ClassReflection> the classes the component at the position may be of, none where not known
	 */
	public function classesAt(Position $position, Scope $tracker): array
	{
		$scope = $position->getScope();
		$known = $scope === null || in_array(null, $position->getPath(), true)
			? null
			: $this->children->childOf($scope->getName(), implode('-', $position->getPath()));
		if ($known === null) {
			return [];
		}

		$known->track($tracker);
		$classes = [];
		foreach ($known->getClasses() as $class) {
			if ($this->reflectionProvider->hasClass($class)) {
				$classes[] = $this->reflectionProvider->getClass($class);
			}
		}

		return $classes;
	}

}
