<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeHolder;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeState;
use OriPhpstan\Trace\Compose\ConvergingState;
use OriPhpstan\Trace\Compose\DomainState;
use OriPhpstan\Trace\Compose\ValueId;
use function assert;
use function ksort;
use function strlen;
use function strncmp;

/**
 * What one path knows of the components it follows: per object its possible attachments and whether it escaped to code
 * the trace does not read; per local of a live body, the one object it holds on every path joined here.
 */
final class AttachmentTraceState implements ConvergingState, ComponentTreeHolder
{

	public const DETACHED = 1;

	public const ATTACHED = 2;

	public const UNKNOWN = 4;

	/**
	 * Stored where code the trace does not read may reach it: every later call may change it.
	 */
	public const ESCAPED = 8;

	/**
	 * ATTACHED and UNKNOWN shifted: added since the component's last detach began, and left by the listeners it ran.
	 */
	private const SINCE = 3;

	private const LEFT = 5;

	private const MOVES = self::ATTACHED | self::UNKNOWN;

	public const NOT_EXACT = "\0?";

	/** @var array<string, int> */
	private array $objects;

	/** @var array<string, array<string, string>> */
	private array $exact;

	/** @var array<string, array<string, true>> */
	private array $poisoned;

	/** @var array<string, array<string, true>> */
	private array $listeners;

	private ComponentTreeState $tree;

	/**
	 * @param array<string, int> $objects
	 * @param array<string, array<string, string>> $exact
	 * @param array<string, array<string, true>> $poisoned
	 * @param array<string, array<string, true>> $listeners
	 */
	private function __construct(
		array $objects,
		array $exact,
		array $poisoned,
		array $listeners,
		ComponentTreeState $tree
	)
	{
		$this->objects = $objects;
		$this->exact = $exact;
		$this->poisoned = $poisoned;
		$this->listeners = $listeners;
		$this->tree = $tree;
	}

	public static function initial(): self
	{
		return new self(
			[],
			[],
			[],
			[],
			ComponentTreeState::empty()->withParent(ValueId::ENTRY, ComponentTreeState::LATER),
		);
	}

	public function getComponentTree(): ComponentTreeState
	{
		return $this->tree;
	}

	public function withComponentTree(ComponentTreeState $tree): self
	{
		return new self($this->objects, $this->exact, $this->poisoned, $this->listeners, $tree);
	}

	public function attachment(string $object): ?int
	{
		return $this->objects[$object] ?? null;
	}

	/**
	 * @return array<string, int>
	 */
	public function objects(): array
	{
		return $this->objects;
	}

	public function withAttachment(string $object, int $attachment): self
	{
		if (($this->objects[$object] ?? null) === $attachment) {
			return $this;
		}

		$objects = $this->objects;
		$objects[$object] = $attachment;

		return new self($objects, $this->exact, $this->poisoned, $this->listeners, $this->tree);
	}

	/**
	 * The attachment added to what the object may be: attached, or reachable by unread code, from here on.
	 */
	public function withAdded(string $object, int $attachment): self
	{
		$held = $this->objects[$object] ?? null;

		return $held === null ? $this : $this->withAttachment($object, $held | self::since($attachment));
	}

	/**
	 * The one object the call is on moved: what it was is gone but for the escape.
	 */
	public function withMoved(string $object, int $attachment): self
	{
		$held = $this->objects[$object] ?? null;

		return $held === null
			? $this
			: $this->withAttachment($object, self::since($attachment) | ($held & self::ESCAPED));
	}

	private static function since(int $attachment): int
	{
		return $attachment | (($attachment & self::MOVES) << self::SINCE);
	}

	/**
	 * A detach of the objects begins: their listeners run next.
	 *
	 * @param array<string, true> $objects
	 */
	public function withListenersRunning(array $objects): self
	{
		$state = $this;
		foreach ($objects as $object => $_) {
			$held = $state->objects[$object] ?? null;
			$state = $held === null
				? $state
				: $state->withAttachment(
					$object,
					$held & ~((self::MOVES << self::SINCE) | (self::MOVES << self::LEFT)),
				);
		}

		return $state;
	}

	/**
	 * The listeners of a detach of the objects ran: what they added since it began is what they left.
	 *
	 * @param array<string, true> $objects
	 */
	public function withListenersRun(array $objects): self
	{
		$state = $this;
		foreach ($objects as $object => $_) {
			$held = $state->objects[$object] ?? null;
			$state = $held === null
				? $state
				: $state->withAttachment($object, $held | ((($held >> self::SINCE) & self::MOVES) << self::LEFT));
		}

		return $state;
	}

	/**
	 * What the listeners of a detach left of the object: ATTACHED where one put it back, UNKNOWN where unread code may.
	 */
	public function leftByListeners(string $object): int
	{
		return (($this->objects[$object] ?? 0) >> self::LEFT) & self::MOVES;
	}

	/**
	 * @return array<string, true> callables a detach of the object may run, ValueId::UNKNOWN for one not known
	 */
	public function listeners(string $object): array
	{
		return $this->listeners[$object] ?? [];
	}

	public function hasListeners(): bool
	{
		return $this->listeners !== [];
	}

	/**
	 * @param array<string, true> $callables
	 */
	public function withListeners(string $object, array $callables): self
	{
		$listeners = $this->listeners;
		$listeners[$object] = ($listeners[$object] ?? []) + $callables;

		return new self($this->objects, $this->exact, $this->poisoned, $listeners, $this->tree);
	}

	/**
	 * A new object of an allocation site: a local still naming the site holds an older one of it.
	 */
	public function withAllocated(string $object): self
	{
		$exact = $this->exact;
		if (isset($this->objects[$object])) {
			foreach ($exact as $activation => $names) {
				foreach ($names as $name => $held) {
					if ($held === $object) {
						$exact[$activation][$name] = self::NOT_EXACT;
					}
				}
			}
		}

		$objects = $this->objects;
		$objects[$object] = self::DETACHED;

		return new self($objects, $exact, $this->poisoned, $this->listeners, $this->tree);
	}

	public function exact(string $activation, string $name): ?string
	{
		return $this->exact[$activation][$name] ?? null;
	}

	public function withExact(string $activation, string $name, string $object): self
	{
		if (($this->exact[$activation][$name] ?? null) === $object) {
			return $this;
		}

		$exact = $this->exact;
		$exact[$activation][$name] = $object;

		return new self($this->objects, $exact, $this->poisoned, $this->listeners, $this->tree);
	}

	public function withoutExact(string $activation, string $prefix): self
	{
		if (!isset($this->exact[$activation])) {
			return $this;
		}

		$exact = $this->exact;
		foreach ($exact[$activation] as $name => $_) {
			if (strncmp($name, $prefix, strlen($prefix)) === 0) {
				unset($exact[$activation][$name]);
			}
		}

		if ($exact[$activation] === []) {
			unset($exact[$activation]);
		}

		return new self($this->objects, $exact, $this->poisoned, $this->listeners, $this->tree);
	}

	public function isPoisoned(string $activation, string $name): bool
	{
		return isset($this->poisoned[$activation][$name]) || isset($this->poisoned[$activation]["\0*"]);
	}

	/**
	 * A local written by reference, or by code the trace does not read: it holds no known object from here on.
	 */
	public function withPoisoned(string $activation, ?string $name): self
	{
		$key = $name ?? "\0*";
		if (isset($this->poisoned[$activation][$key])) {
			return $this;
		}

		$poisoned = $this->poisoned;
		$poisoned[$activation][$key] = true;

		return new self($this->objects, $this->exact, $poisoned, $this->listeners, $this->tree);
	}

	public function joinedWith(DomainState $other, string $reason): DomainState
	{
		assert($other instanceof self);
		if ($other === $this) {
			return $this;
		}

		$objects = $this->objects;
		foreach ($other->objects as $object => $attachment) {
			$objects[$object] = ($objects[$object] ?? 0) | $attachment;
		}

		$exact = [];
		foreach ($this->exact + $other->exact as $activation => $_) {
			$mine = $this->exact[$activation] ?? [];
			$theirs = $other->exact[$activation] ?? [];
			foreach ($mine + $theirs as $name => $__) {
				$held = $mine[$name] ?? null;
				$exact[$activation][$name] = $held !== null && $held === ($theirs[$name] ?? null)
					? $held
					: self::NOT_EXACT;
			}
		}

		$poisoned = $this->poisoned;
		foreach ($other->poisoned as $activation => $names) {
			$poisoned[$activation] = ($poisoned[$activation] ?? []) + $names;
		}

		$tree = $this->tree->joinedWith($other->tree, $reason);
		assert($tree instanceof ComponentTreeState);

		$listeners = $this->listeners;
		foreach ($other->listeners as $object => $callables) {
			$listeners[$object] = ($listeners[$object] ?? []) + $callables;
		}

		return new self($objects, $exact, $poisoned, $listeners, $tree);
	}

	public function covers(DomainState $other): bool
	{
		assert($other instanceof self);
		$joined = $this->joinedWith($other, '');
		assert($joined instanceof self);

		return self::normalized($joined) === self::normalized($this) && $this->tree->covers($other->tree);
	}

	/**
	 * @return array{array<string, int>, array<string, array<string, string>>, array<string, array<string, true>>, array<string, array<string, true>>}
	 */
	private static function normalized(self $state): array
	{
		$objects = $state->objects;
		ksort($objects);
		$exact = [];
		foreach ($state->exact as $activation => $names) {
			ksort($names);
			$exact[$activation] = $names;
		}

		ksort($exact);
		$poisoned = [];
		foreach ($state->poisoned as $activation => $names) {
			ksort($names);
			$poisoned[$activation] = $names;
		}

		ksort($poisoned);
		$listeners = [];
		foreach ($state->listeners as $object => $callables) {
			ksort($callables);
			$listeners[$object] = $callables;
		}

		ksort($listeners);

		return [$objects, $exact, $poisoned, $listeners];
	}

}
