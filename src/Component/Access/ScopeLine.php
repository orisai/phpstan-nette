<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use function array_intersect;
use function array_key_exists;
use function array_slice;
use function array_values;
use function count;
use function in_array;

/**
 * One `@orisai-nette-component-scope` line: who may do what, on which path inside the class.
 */
final class ScopeLine
{

	/** @var non-empty-list<Actor::*> */
	private array $actors;

	/** @var non-empty-list<Action::*> */
	private array $actions;

	/** @var list<string> */
	private array $path;

	private ?string $class;

	/**
	 * @param non-empty-list<Actor::*> $actors
	 * @param non-empty-list<Action::*> $actions
	 * @param list<string> $path the names from the class down, empty for any path
	 * @param string|null $class the class of the component to add, null for any
	 */
	public function __construct(array $actors, array $actions, array $path, ?string $class)
	{
		$this->actors = $actors;
		$this->actions = $actions;
		$this->path = $path;
		$this->class = $class;
	}

	/**
	 * @return list<string>
	 */
	public function getPath(): array
	{
		return $this->path;
	}

	/**
	 * @return non-empty-list<Actor::*>
	 */
	public function getActors(): array
	{
		return $this->actors;
	}

	public function getClass(): ?string
	{
		return $this->class;
	}

	/**
	 * @return non-empty-list<Action::*>
	 */
	public function getActions(): array
	{
		return $this->actions;
	}

	/**
	 * @param Actor::* $actor
	 */
	public function isFor(string $actor): bool
	{
		return in_array($actor, $this->actors, true) || in_array(Actor::ANYONE, $this->actors, true);
	}

	/**
	 * @param Action::* $action
	 */
	public function allows(string $action): bool
	{
		return in_array($action, $this->actions, true) || in_array(Action::ANY, $this->actions, true);
	}

	/**
	 * Whether the path is the line's or below it.
	 *
	 * @param list<string|null> $path null for a name the analysis does not know
	 */
	public function covers(array $path): bool
	{
		return array_slice($path, 0, count($this->path)) === $this->path;
	}

	/**
	 * The actors and actions of the line that allow the actor to do the action.
	 *
	 * @param Actor::* $actor
	 * @param Action::*|null $action null for one not known, which may also be done to what is below the path
	 * @param list<string|null> $path null for a name the analysis does not know, which may be the one of the line
	 * @return list<Actor::*|Action::*> none where the line does not say anything of it
	 */
	public function usedBy(string $actor, ?string $action, array $path): array
	{
		foreach ($this->path as $index => $name) {
			if (!array_key_exists($index, $path)) {
				if ($action !== null) {
					return [];
				}
			} elseif ($path[$index] !== null && $path[$index] !== $name) {
				return [];
			}
		}

		$actors = array_intersect($this->actors, [$actor, Actor::ANYONE]);
		$actions = $action === null ? $this->actions : array_intersect($this->actions, [$action, Action::ANY]);

		return $actors === [] || $actions === [] ? [] : [...array_values($actors), ...array_values($actions)];
	}

	/**
	 * Whether everything the line allows the other one allows too.
	 */
	public function isCoveredBy(self $other): bool
	{
		foreach ($this->actors as $actor) {
			if (!$other->isFor($actor)) {
				return false;
			}
		}

		foreach ($this->actions as $action) {
			if (!$other->allows($action)) {
				return false;
			}
		}

		return $other->covers($this->path) && ($other->class === null || $other->class === $this->class);
	}

}
