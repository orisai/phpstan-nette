<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PhpParser\Node\Expr\MethodCall;
use PHPStan\Reflection\ClassReflection;
use function array_slice;
use function count;
use function spl_object_id;

/**
 * Where a component is, seen from the code acting on it: the scope it belongs to, its path there and the scopes read on
 * the way.
 */
final class Position
{

	/** The code is of the scope's class, or holds a component no scope has. */
	public const INSIDE = 'inside';

	/** The first component on the way from the object the code runs on is of a name the analysis does not follow. */
	public const UNNAMED = 'unnamed';

	/** The first component on the way is each one a loop goes through. */
	public const EACH = 'each';

	private ?ClassReflection $scope;

	/** @var self::INSIDE|Actor::PARENT|Actor::ANYONE */
	private string $actor;

	/** @var list<string|null> */
	private array $path;

	/** @var list<Position> */
	private array $crossed;

	private bool $own;

	private bool $given = false;

	/** @var self::UNNAMED|self::EACH|null */
	private ?string $start = null;

	private ?MethodCall $getter = null;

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
		$down = new self($this->scope, $this->actor, [...$this->path, $name], $this->crossed, $this->own);
		$down->start = $this->start;
		$down->getter = $this->getter;

		return $down;
	}

	/**
	 * The position whose components are reached in a way the analysis does not follow.
	 *
	 * @param self::UNNAMED|self::EACH $start
	 */
	public function startingAt(string $start): self
	{
		$starting = clone $this;
		$starting->start = $start;

		return $starting;
	}

	/**
	 * The component as one a method of the object the code runs on returns.
	 */
	public function returnedBy(MethodCall $getter): self
	{
		$returned = clone $this;
		$returned->getter = $getter;

		return $returned;
	}

	public function getGetter(): ?MethodCall
	{
		return $this->getter;
	}

	/**
	 * @return self::UNNAMED|self::EACH|null null where the names are followed
	 */
	public function getStart(): ?string
	{
		return $this->start;
	}

	/**
	 * The same component known to be of a narrower class.
	 *
	 * @param bool $inside whether the code is of that class
	 */
	public function of(ClassReflection $scope, bool $inside): self
	{
		$narrowed = new self($scope, $inside ? self::INSIDE : $this->actor, $this->path, $this->crossed, $this->own);
		$narrowed->start = $this->start;

		return $narrowed;
	}

	/**
	 * The component at the position where it is a scope of its own.
	 *
	 * @param bool $inside whether the code is of the class of that scope
	 */
	public function enter(ClassReflection $scope, bool $inside): self
	{
		$entered = new self(
			$scope,
			$inside ? self::INSIDE : ($this->actor === self::INSIDE ? Actor::PARENT : Actor::ANYONE),
			[],
			[...$this->crossed, new self($this->scope, $this->actor, $this->path, [], $this->own)],
		);
		$entered->start = $this->start;

		return $entered;
	}

	/**
	 * @return string equal for equal positions
	 */
	public function describe(): string
	{
		$description = ($this->scope === null ? '' : $this->scope->getName()) . ' ' . $this->actor
			. ($this->start === null ? '' : ' ' . $this->start)
			. ($this->getter === null ? '' : ' ' . spl_object_id($this->getter));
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
