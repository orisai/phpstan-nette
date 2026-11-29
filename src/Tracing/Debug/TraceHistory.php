<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Debug;

use OriPhpstan\Nette\Tracing\Compose\DomainState;
use function array_slice;
use function assert;
use function count;
use function implode;

// What happened on one path of a recorded trace (TraceRecording): each event by its key, true when it happened on every
// path joined into this one, and the arms and loops the path is inside.
/**
 * @internal
 */
final class TraceHistory implements DomainState
{

	/** @var array<string, bool> */
	private array $events;

	/** @var list<string> */
	private array $context;

	/**
	 * @param array<string, bool> $events
	 * @param list<string> $context
	 */
	public function __construct(array $events = [], array $context = [])
	{
		$this->events = $events;
		$this->context = $context;
	}

	public function with(string $event): self
	{
		if ($this->events[$event] ?? false) {
			return $this;
		}

		$events = $this->events;
		$events[$event] = true;

		return new self($events, $this->context);
	}

	public function within(string $label): self
	{
		$context = $this->context;
		$context[] = $label;

		return new self($this->events, $context);
	}

	public function without(string $label): self
	{
		for ($index = count($this->context) - 1; $index >= 0; $index--) {
			if ($this->context[$index] === $label) {
				return new self($this->events, array_slice($this->context, 0, $index));
			}
		}

		return $this;
	}

	/**
	 * @return array<string, bool>
	 */
	public function getEvents(): array
	{
		return $this->events;
	}

	/**
	 * @return list<string>
	 */
	public function getContext(): array
	{
		return $this->context;
	}

	public function contextKey(): string
	{
		return implode("\0", $this->context);
	}

	public function joinedWith(DomainState $other, string $reason): DomainState
	{
		assert($other instanceof self);
		if ($other->events === $this->events && $other->context === $this->context) {
			return $this;
		}

		$events = [];
		foreach ($this->events + $other->events as $event => $_) {
			$events[$event] = ($this->events[$event] ?? false) && ($other->events[$event] ?? false);
		}

		$context = [];
		foreach ($this->context as $index => $label) {
			if (($other->context[$index] ?? null) !== $label) {
				break;
			}

			$context[] = $label;
		}

		return new self($events, $context);
	}

}
