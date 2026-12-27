<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Trace\Compose\DomainState;
use OriPhpstan\Trace\Compose\ValueId;
use function array_intersect_key;
use function array_keys;
use function assert;
use function implode;
use function in_array;
use function ksort;
use function strlen;
use function strncmp;
use const SORT_STRING;

/**
 * The children each container a path follows holds, by parent: per name whether it holds it and the objects it may
 * be, and the reasons a container may hold children the path does not name; a container not followed is not kept.
 */
final class ComponentTreeState implements ComponentTreeHolder
{

	public const DYNAMIC_NAME = 'a child is added under a name that is not a literal';

	public const ESCAPED = 'the container is handed to code the trace does not read';

	public const OVERRIDE = 'createComponent() is overridden';

	public const NULLABLE = 'the factory of the multiplier may return null';

	public const UNREAD_FACTORY = ContainerLazyRead::UNREAD_FACTORY;

	public const LATER = 'a method running after the constructor may add a child';

	public const UNREAD_CREATOR = 'the container is created by code the trace does not read';

	public const DECLARED = 'the container is the one a subclass creates';

	public const BUDGET = 'the trace spent its budget, so it did not read all code that may add a child';

	/**
	 * The name of a child a guard on the child's parent proved (`$form->getParent() === $c`), its own name not known.
	 */
	private const GUARDED = "\0parentOf:";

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

	/**
	 * Whether the tree holds everything another one holds: joining it changes nothing.
	 */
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

			ksort($names, SORT_STRING);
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

	/**
	 * This tree with each container the other one follows open for what it is open for there.
	 */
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

	/**
	 * A container followed from here on, holding no child, or open for the reason.
	 */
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

	/**
	 * The presence of a child were the container not open for the reason.
	 *
	 * @return Certainty::*
	 */
	public function presenceUnless(string $parent, string $name, string $reason): string
	{
		if (!isset($this->open[$parent])) {
			return Certainty::UNKNOWN; // @codeCoverageIgnore every caller passes a tracked parent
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
	 * Why a read may find no child in the container: a multiplier lacks only one its factory gives no component for.
	 *
	 * @return list<string>
	 */
	public function reasonsOfRead(string $parent): array
	{
		$reasons = $this->openReasons($parent);

		foreach ([self::NULLABLE, self::UNREAD_FACTORY] as $reason) {
			if (in_array($reason, $reasons, true)) {
				return [$reason];
			}
		}

		return $reasons;
	}

	/**
	 * @return list<string>
	 */
	public function openReasons(string $parent): array
	{
		return array_keys($this->open[$parent] ?? []);
	}

	/**
	 * The container holds the child from here on, as one of the objects (an object the trace does not know when none).
	 *
	 * @param array<string, true> $held
	 */
	public function withPresent(string $parent, string $name, array $held): self
	{
		if (!isset($this->open[$parent])) {
			return $this; // @codeCoverageIgnore every caller passes a tracked parent
		}

		$children = $this->children;
		$children[$parent][$name] = [Certainty::HAPPENS, self::known($parent, $name, $held)];

		return new self($children, $this->open);
	}

	/**
	 * The container may hold the child from here on: the call adding it may be on another object.
	 *
	 * @param array<string, true> $held
	 */
	public function withMaybePresent(string $parent, string $name, array $held): self
	{
		$presence = $this->presence($parent, $name);
		if ($presence === Certainty::UNKNOWN) {
			return $this; // @codeCoverageIgnore every caller passes a tracked parent
		}

		$children = $this->children;
		$children[$parent][$name] = [
			$presence === Certainty::HAPPENS ? Certainty::HAPPENS : Certainty::MAYBE,
			$this->held($parent, $name) + self::known($parent, $name, $held),
		];

		return new self($children, $this->open);
	}

	/**
	 * An object the trace does not know is the child named for its parent and name.
	 *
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
			return $this; // @codeCoverageIgnore every caller passes a tracked parent
		}

		$children = $this->children;
		$children[$parent][$name] = [Certainty::NEVER, []];

		return new self($children, $this->open);
	}

	/**
	 * The child may have been removed: held on the paths it was not.
	 */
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

	/**
	 * The container holds one of the objects as a child under a name not known, as a guard on the object's parent
	 * proved.
	 *
	 * @param non-empty-array<string, true> $held
	 */
	public function withGuardedChild(string $parent, array $held): self
	{
		if (!isset($this->open[$parent])) {
			return $this; // @codeCoverageIgnore every caller passes a tracked parent
		}

		ksort($held);
		$children = $this->children;
		$children[$parent][self::GUARDED . implode(',', array_keys($held))] = [Certainty::HAPPENS, $held];

		return new self($children, $this->open);
	}

	/**
	 * The object is no child of the container, as a guard on its parent proved: a name holding only it is absent where
	 * the container is closed; null where the container holds it for certain.
	 */
	public function withoutChild(string $parent, string $object): ?self
	{
		if (!isset($this->open[$parent])) {
			return $this;
		}

		$children = $this->children;
		foreach ($children[$parent] as $name => [$presence, $held]) {
			if (!isset($held[$object])) {
				continue;
			}

			if ($held === [$object => true] && $presence === Certainty::HAPPENS) {
				return null;
			}

			if ($held === [$object => true] && $this->open[$parent] === []) {
				$children[$parent][$name] = [Certainty::NEVER, []];

				continue;
			}

			unset($held[$object]);
			$children[$parent][$name] = [$presence, $held];
		}

		return new self($children, $this->open);
	}

	/**
	 * What the guards proved of the container's children may no longer hold: a child may have been detached.
	 */
	public function withGuardsWeakened(string $parent): self
	{
		$children = $this->children;
		foreach ($children[$parent] ?? [] as $name => [$presence, $held]) {
			if ($presence === Certainty::HAPPENS && self::isGuarded((string) $name)) {
				$children[$parent][$name] = [Certainty::MAYBE, $held];
			}
		}

		return $children === $this->children ? $this : new self($children, $this->open);
	}

	/**
	 * What the guards proved of the objects' parents may no longer hold: one of them may have been detached.
	 *
	 * @param array<string, true> $objects
	 */
	public function withGuardsOfWeakened(array $objects): self
	{
		$children = $this->children;
		foreach ($children as $parent => $names) {
			foreach ($names as $name => [$presence, $held]) {
				if (
					$presence === Certainty::HAPPENS
					&& self::isGuarded((string) $name)
					&& array_intersect_key($held, $objects) !== []
				) {
					$children[$parent][$name] = [Certainty::MAYBE, $held];
				}
			}
		}

		return $children === $this->children ? $this : new self($children, $this->open);
	}

	/**
	 * A name taken out of the container may have been a guarded child, unless every object it may be is one the trace
	 * knows and none a guard proved.
	 */
	public function withGuardsWeakenedByRemoval(string $parent, string $name): self
	{
		$held = $this->held($parent, $name);
		foreach ($held as $object => $_) {
			if (!ValueId::isAllocation($object)) {
				return $this->withGuardsWeakened($parent);
			}
		}

		return $held === [] ? $this->withGuardsWeakened($parent) : $this->withGuardsOfWeakened($held);
	}

	/**
	 * Whether a guard proved a child of one of the objects or one of them a child.
	 *
	 * @param array<string, true> $objects
	 */
	public function guards(array $objects): bool
	{
		foreach ($this->children as $parent => $names) {
			foreach ($names as $name => [$presence, $held]) {
				if (
					$presence === Certainty::HAPPENS
					&& self::isGuarded((string) $name)
					&& (isset($objects[$parent]) || array_intersect_key($held, $objects) !== [])
				) {
					return true;
				}
			}
		}

		return false;
	}

	public static function isGuarded(string $name): bool
	{
		return strncmp($name, self::GUARDED, strlen(self::GUARDED)) === 0;
	}

	/**
	 * The container may hold any child from here on, one removed before included; what code reaching it may have
	 * detached, a guarded child among them, is no longer held for certain.
	 */
	public function withOpened(string $parent, string $reason): self
	{
		if (!isset($this->open[$parent])) {
			return $this;
		}

		if (isset($this->open[$parent][$reason])) {
			return $this->withGuardsWeakened($parent);
		}

		$open = $this->open;
		$open[$parent][$reason] = true;
		$children = $this->withGuardsWeakened($parent)->children;
		foreach ($children[$parent] as $name => [$presence]) {
			if ($presence === Certainty::NEVER) {
				unset($children[$parent][$name]);
			}
		}

		return new self($children, $open);
	}

	/**
	 * Every container the path follows open for the reason.
	 */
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
		if ($other === $this) {
			return $this;
		}

		$children = $this->children;
		$open = $this->open;
		foreach ($other->open as $parent => $reasons) {
			if (!isset($this->open[$parent])) {
				$open[$parent] = $reasons;
				$children[$parent] = $other->children[$parent];

				continue;
			}

			if ($reasons !== $this->open[$parent]) {
				$open[$parent] += $reasons;
			} elseif ($this->children[$parent] === $other->children[$parent]) {
				continue;
			}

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
