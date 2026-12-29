<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PHPStan\Reflection\ClassReflection;

/**
 * An action a scope does not allow the code around it.
 */
final class Violation
{

	private ClassReflection $scope;

	/** @var Actor::PARENT|Actor::ANYONE */
	private string $actor;

	/** @var Action::* */
	private string $action;

	/** @var list<string|null> */
	private array $path;

	private bool $crossing;

	/**
	 * @param Actor::PARENT|Actor::ANYONE $actor
	 * @param Action::* $action
	 * @param list<string|null> $path
	 * @param bool $crossing whether it is the read of a component on the way to the one acted on
	 */
	public function __construct(ClassReflection $scope, string $actor, string $action, array $path, bool $crossing)
	{
		$this->scope = $scope;
		$this->actor = $actor;
		$this->action = $action;
		$this->path = $path;
		$this->crossing = $crossing;
	}

	public function getScope(): ClassReflection
	{
		return $this->scope;
	}

	/**
	 * @return Actor::PARENT|Actor::ANYONE
	 */
	public function getActor(): string
	{
		return $this->actor;
	}

	/**
	 * @return Action::*
	 */
	public function getAction(): string
	{
		return $this->action;
	}

	/**
	 * @return list<string|null>
	 */
	public function getPath(): array
	{
		return $this->path;
	}

	public function isCrossing(): bool
	{
		return $this->crossing;
	}

}
