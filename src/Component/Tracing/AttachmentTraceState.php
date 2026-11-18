<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing;

use OriPhpstan\Nette\Tracing\Compose\ConvergingState;
use OriPhpstan\Nette\Tracing\Compose\DomainState;
use function assert;
use function ksort;
use function strlen;
use function strncmp;

// What one path knows of the components it follows: for each object, the attachments it may have (detached,
// attached, unknown) and whether it was stored where code the trace does not read may reach it; for each local of
// a live body, the one object it holds on every path joined here.
final class AttachmentTraceState implements ConvergingState
{

	public const DETACHED = 1;

	public const ATTACHED = 2;

	public const UNKNOWN = 4;

	// Stored where code the trace does not read may reach it: every later call may change it.
	public const ESCAPED = 8;

	public const NOT_EXACT = "\0?";

	/** @var array<string, int> */
	private array $objects;

	/** @var array<string, array<string, string>> */
	private array $exact;

	/** @var array<string, array<string, true>> */
	private array $poisoned;

	/**
	 * @param array<string, int> $objects
	 * @param array<string, array<string, string>> $exact
	 * @param array<string, array<string, true>> $poisoned
	 */
	private function __construct(array $objects, array $exact, array $poisoned)
	{
		$this->objects = $objects;
		$this->exact = $exact;
		$this->poisoned = $poisoned;
	}

	public static function initial(): self
	{
		return new self([], [], []);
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

		return new self($objects, $this->exact, $this->poisoned);
	}

	// A new object of an allocation site: a local still naming the site holds an older one of it.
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

		return new self($objects, $exact, $this->poisoned);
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

		return new self($this->objects, $exact, $this->poisoned);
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

		return new self($this->objects, $exact, $this->poisoned);
	}

	public function isPoisoned(string $activation, string $name): bool
	{
		return isset($this->poisoned[$activation][$name]) || isset($this->poisoned[$activation]["\0*"]);
	}

	// A local written by reference, or by code the trace does not read: it holds no known object from here on.
	public function withPoisoned(string $activation, ?string $name): self
	{
		$key = $name ?? "\0*";
		if (isset($this->poisoned[$activation][$key])) {
			return $this;
		}

		$poisoned = $this->poisoned;
		$poisoned[$activation][$key] = true;

		return new self($this->objects, $this->exact, $poisoned);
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

		return new self($objects, $exact, $poisoned);
	}

	public function covers(DomainState $other): bool
	{
		$joined = $this->joinedWith($other, '');
		assert($joined instanceof self);

		return self::normalized($joined) === self::normalized($this);
	}

	/**
	 * @return array{array<string, int>, array<string, array<string, string>>, array<string, array<string, true>>}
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

		return [$objects, $exact, $poisoned];
	}

}
