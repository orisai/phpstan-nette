<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Tracing\Compose\DomainState;
use OriPhpstan\Nette\Tracing\Compose\ValueId;
use function array_keys;
use function assert;
use function ksort;

// The children each container a path follows holds, by parent: per name whether the container holds it (a certainty,
// conditional is maybe) and the objects it may be, and the reasons a container may hold children the path does not
// name (open). A container the path does not follow is not kept: what it holds is unknown.
final class ComponentTreeState implements ComponentTreeHolder
{

	public const DYNAMIC_NAME = 'a child is added under a name that is not a literal';

	public const ESCAPED = 'the container is handed to code the trace does not read';

	public const OVERRIDE = 'createComponent() is overridden';

	public const LATER = 'a method running after the constructor may add a child';

	public const UNREAD_CREATOR = 'the container is created by code the trace does not read';

	public const BUDGET = 'the trace spent its budget, so it did not read all code that may add a child';

	/** @var array<string, array<int|string, array{Certainty::*, array<string, true>}>> */
	private array $children;

	/** @var array<string, array<string, true>> */
	private array $open;

	/**
	 * @param array<string, array<int|string, array{Certainty::*, array<string, true>}>> $children
	 * @param array<string, array<string, true>> $open
	 */
	private function __construct(array $children, array $open)
	{
		$this->children = $children;
		$this->open = $open;
	}

	public static function empty(): self
	{
		return new self([], []);
	}

	public function getComponentTree(): self
	{
		return $this;
	}

	public function withComponentTree(self $tree): self
	{
		return $tree;
	}

	// Whether the tree holds everything another one holds: joining it changes nothing.
	public function covers(self $other): bool
	{
		$joined = $this->joinedWith($other, '');
		assert($joined instanceof self);

		return $joined === $this || self::normalized($joined) === self::normalized($this);
	}

	/**
	 * @return array{array<string, array<int|string, array{Certainty::*, array<string, true>}>>, array<string, array<string, true>>}
	 */
	private static function normalized(self $tree): array
	{
		$children = $tree->children;
		ksort($children);
		foreach ($children as $parent => $names) {
			foreach ($names as $name => [$presence, $held]) {
				ksort($held);
				$names[$name] = [$presence, $held];
			}

			ksort($names);
			$children[$parent] = $names;
		}

		$open = $tree->open;
		ksort($open);
		foreach ($open as $parent => $reasons) {
			ksort($reasons);
			$open[$parent] = $reasons;
		}

		return [$children, $open];
	}

	public function isEmpty(): bool
	{
		return $this->open === [];
	}

	public function tracks(string $parent): bool
	{
		return isset($this->open[$parent]);
	}

	/**
	 * @return list<string>
	 */
	public function parents(): array
	{
		return array_keys($this->open);
	}

	// This tree with each container the other one follows open for what it is open for there.
	public function withOpennessOf(self $other): self
	{
		$open = $this->open;
		foreach ($other->open as $parent => $reasons) {
			if (isset($open[$parent])) {
				$open[$parent] = $reasons;
			}
		}

		return new self($this->children, $open);
	}

	// A container followed from here on, holding no child, or open for the reason.
	public function withParent(string $parent, ?string $openReason = null): self
	{
		if (isset($this->open[$parent])) {
			return $openReason === null ? $this : $this->withOpened($parent, $openReason);
		}

		$open = $this->open;
		$open[$parent] = $openReason === null ? [] : [$openReason => true];
		$children = $this->children;
		$children[$parent] = [];

		return new self($children, $open);
	}

	/**
	 * @return Certainty::*
	 */
	public function presence(string $parent, string $name): string
	{
		if (!isset($this->open[$parent])) {
			return Certainty::UNKNOWN;
		}

		if (isset($this->children[$parent][$name])) {
			return $this->children[$parent][$name][0];
		}

		return $this->open[$parent] === [] ? Certainty::NEVER : Certainty::MAYBE;
	}

	// The presence of a child were the container not open for the reason.

	/**
	 * @return Certainty::*
	 */
	public function presenceUnless(string $parent, string $name, string $reason): string
	{
		if (!isset($this->open[$parent])) {
			return Certainty::UNKNOWN;
		}

		if (isset($this->children[$parent][$name])) {
			return $this->children[$parent][$name][0];
		}

		$open = $this->open[$parent];
		unset($open[$reason]);

		return $open === [] ? Certainty::NEVER : Certainty::MAYBE;
	}

	/**
	 * @return array<string, true>
	 */
	public function held(string $parent, string $name): array
	{
		return $this->children[$parent][$name][1] ?? [];
	}

	/**
	 * @return array<int|string, array{Certainty::*, array<string, true>}>
	 */
	public function children(string $parent): array
	{
		return $this->children[$parent] ?? [];
	}

	/**
	 * @return list<string>
	 */
	public function openReasons(string $parent): array
	{
		return array_keys($this->open[$parent] ?? []);
	}

	// The container holds the child from here on, as one of the objects (an object the trace does not know when none).

	/**
	 * @param array<string, true> $held
	 */
	public function withPresent(string $parent, string $name, array $held): self
	{
		if (!isset($this->open[$parent])) {
			return $this;
		}

		$children = $this->children;
		$children[$parent][$name] = [Certainty::HAPPENS, self::known($parent, $name, $held)];

		return new self($children, $this->open);
	}

	// The container may hold the child from here on: the call adding it may be on another object.

	/**
	 * @param array<string, true> $held
	 */
	public function withMaybePresent(string $parent, string $name, array $held): self
	{
		$presence = $this->presence($parent, $name);
		if ($presence === Certainty::UNKNOWN) {
			return $this;
		}

		$children = $this->children;
		$children[$parent][$name] = [
			$presence === Certainty::HAPPENS ? Certainty::HAPPENS : Certainty::MAYBE,
			$this->held($parent, $name) + self::known($parent, $name, $held),
		];

		return new self($children, $this->open);
	}

	// An object the trace does not know is the child named for its parent and name.

	/**
	 * @param array<string, true> $held
	 * @return array<string, true>
	 */
	private static function known(string $parent, string $name, array $held): array
	{
		if (!isset($held[ValueId::UNKNOWN])) {
			return $held;
		}

		unset($held[ValueId::UNKNOWN]);
		$child = ComponentTree::childId($parent, $name);
		if ($child !== null) {
			$held[$child] = true;
		}

		return $held;
	}

	public function withAbsent(string $parent, string $name): self
	{
		if (!isset($this->open[$parent])) {
			return $this;
		}

		$children = $this->children;
		$children[$parent][$name] = [Certainty::NEVER, []];

		return new self($children, $this->open);
	}

	// The child may have been removed: held on the paths it was not.
	public function withMaybeAbsent(string $parent, string $name): self
	{
		$presence = $this->presence($parent, $name);
		if ($presence === Certainty::NEVER || $presence === Certainty::UNKNOWN) {
			return $this;
		}

		$children = $this->children;
		$children[$parent][$name] = [Certainty::MAYBE, $this->held($parent, $name)];

		return new self($children, $this->open);
	}

	// The container may hold any child from here on, one removed before included.
	public function withOpened(string $parent, string $reason): self
	{
		if (!isset($this->open[$parent]) || isset($this->open[$parent][$reason])) {
			return $this;
		}

		$open = $this->open;
		$open[$parent][$reason] = true;
		$children = $this->children;
		foreach ($children[$parent] as $name => [$presence]) {
			if ($presence === Certainty::NEVER) {
				unset($children[$parent][$name]);
			}
		}

		return new self($children, $open);
	}

	// Every container the path follows open for the reason.
	public function withEveryOpened(string $reason): self
	{
		$tree = $this;
		foreach (array_keys($this->open) as $parent) {
			$tree = $tree->withOpened($parent, $reason);
		}

		return $tree;
	}

	public function joinedWith(DomainState $other, string $reason): DomainState
	{
		assert($other instanceof self);
		if ($other === $this || $other->open === []) {
			return $this;
		}

		if ($this->open === []) {
			return $other;
		}

		$children = $this->children;
		$open = $this->open;
		foreach ($other->open as $parent => $reasons) {
			if (!isset($this->open[$parent])) {
				$open[$parent] = $reasons;
				$children[$parent] = $other->children[$parent];

				continue;
			}

			$open[$parent] += $reasons;
			$names = $this->children[$parent] + $other->children[$parent];
			foreach ($names as $key => $_) {
				$name = (string) $key;
				$left = $this->presence($parent, $name);
				$right = $other->presence($parent, $name);
				$children[$parent][$name] = [
					$left === $right ? $left : Certainty::MAYBE,
					$this->held($parent, $name) + $other->held($parent, $name),
				];
			}
		}

		return new self($children, $open);
	}

}
