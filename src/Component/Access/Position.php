<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PHPStan\Reflection\ClassReflection;
use function array_slice;
use function count;

/**
 * Where a component is, seen from the code acting on it: the scope it belongs to, its path there and the scopes read on
 * the way.
 */
final class Position
{

	/** The code is of the scope's class, or holds a component no scope has. */
	public const INSIDE = 'inside';

	private ?ClassReflection $scope;

	/** @var self::INSIDE|Actor::PARENT|Actor::ANYONE */
	private string $actor;

	/** @var list<string|null> */
	private array $path;

	/** @var list<Position> */
	private array $crossed;

	private bool $own;

	private bool $given = false;

	/**
	 * @param ClassReflection|null $scope null for a component no scope has
	 * @param self::INSIDE|Actor::PARENT|Actor::ANYONE $actor
	 * @param list<string|null> $path the names from the scope down, null for one the analysis does not know
	 * @param list<Position> $crossed the components of other scopes the code reads to get here, outermost first
	 * @param bool $own whether the scope is the object the code runs on
	 */
	public function __construct(
		?ClassReflection $scope,
		string $actor,
		array $path = [],
		array $crossed = [],
		bool $own = false
	)
	{
		$this->scope = $scope;
		$this->actor = $actor;
		$this->path = $path;
		$this->crossed = $crossed;
		$this->own = $own;
	}

	public function getScope(): ?ClassReflection
	{
		return $this->scope;
	}

	/**
	 * @return self::INSIDE|Actor::PARENT|Actor::ANYONE
	 */
	public function getActor(): string
	{
		return $this->actor;
	}

	/**
	 * @return list<string|null>
	 */
	public function getPath(): array
	{
		return $this->path;
	}

	/**
	 * @return list<Position>
	 */
	public function getCrossed(): array
	{
		return $this->crossed;
	}

	/**
	 * Whether a method of the scope gave the component to the code.
	 */
	public function isGiven(): bool
	{
		return $this->given;
	}

	/**
	 * The component at the position given by a method of an object, so that nothing on the way to it is read.
	 *
	 * @param self::INSIDE|Actor::PARENT|Actor::ANYONE $actor
	 */
	public function givenBy(self $holder, string $actor): self
	{
		$given = new self($this->scope, $actor, $this->path, $holder->crossed);
		$given->given = true;

		return $given;
	}

	public function isOwn(): bool
	{
		return $this->own;
	}

	/**
	 * Whether nothing of a scope of another class is reached.
	 */
	public function isFree(): bool
	{
		foreach ($this->crossed as $crossed) {
			if ($crossed->actor !== self::INSIDE) {
				return false;
			}
		}

		return $this->actor === self::INSIDE;
	}

	public function down(?string $name): self
	{
		return new self($this->scope, $this->actor, [...$this->path, $name], $this->crossed, $this->own);
	}

	/**
	 * The same component known to be of a narrower class.
	 *
	 * @param bool $inside whether the code is of that class
	 */
	public function of(ClassReflection $scope, bool $inside): self
	{
		return new self($scope, $inside ? self::INSIDE : $this->actor, $this->path, $this->crossed, $this->own);
	}

	/**
	 * The component at the position where it is a scope of its own.
	 *
	 * @param bool $inside whether the code is of the class of that scope
	 */
	public function enter(ClassReflection $scope, bool $inside): self
	{
		return new self(
			$scope,
			$inside ? self::INSIDE : ($this->actor === self::INSIDE ? Actor::PARENT : Actor::ANYONE),
			[],
			[...$this->crossed, new self($this->scope, $this->actor, $this->path, [], $this->own)],
		);
	}

	/**
	 * @return string equal for equal positions
	 */
	public function describe(): string
	{
		$description = ($this->scope === null ? '' : $this->scope->getName()) . ' ' . $this->actor;
		foreach ($this->path as $name) {
			$description .= '-' . ($name ?? '*');
		}

		foreach ($this->crossed as $crossed) {
			// Whose own component is crossed makes no difference.
			$description .= '|' . ($crossed->actor === self::INSIDE ? self::INSIDE : $crossed->describe());
		}

		return $description;
	}

	/**
	 * Where the component itself is attached: for one that is a scope, its place in the scope around it.
	 */
	public function place(): self
	{
		$crossed = $this->crossed;
		if ($this->path !== [] || $crossed === []) {
			return $this;
		}

		$around = $crossed[count($crossed) - 1];

		return new self(
			$around->scope,
			$around->actor,
			$around->path,
			array_slice($crossed, 0, -1),
			$around->own,
		);
	}

}
