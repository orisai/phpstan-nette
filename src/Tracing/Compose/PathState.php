<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use function array_key_exists;
use function serialize;

// One path through the traced code: the lifecycle's own variables (an action, a view), which keep two paths
// apart, the values each live body's locals may hold, and the domain's state; locals and the domain join.
final class PathState
{

	/** @var array<string, string|null> */
	private array $vars;

	private DomainState $domain;

	/** @var array<string, array<string, array<string, true>>> */
	private array $locals;

	private ?string $key = null;

	/** @var array<string, string> */
	private array $localsKeys = [];

	/**
	 * @param array<string, string|null> $vars
	 * @param array<string, array<string, array<string, true>>> $locals
	 */
	public function __construct(array $vars, DomainState $domain, array $locals = [])
	{
		$this->vars = $vars;
		$this->domain = $domain;
		$this->locals = $locals;
	}

	public function key(): string
	{
		return $this->key ??= serialize($this->vars);
	}

	public function hasVar(string $name): bool
	{
		return isset($this->vars[$name]) || array_key_exists($name, $this->vars);
	}

	public function getVar(string $name): ?string
	{
		return $this->vars[$name] ?? null;
	}

	public function withVar(string $name, ?string $value): self
	{
		$vars = $this->vars;
		$vars[$name] = $value;

		return new self($vars, $this->domain, $this->locals);
	}

	public function withoutVar(string $name): self
	{
		$vars = $this->vars;
		unset($vars[$name]);

		return new self($vars, $this->domain, $this->locals);
	}

	public function getDomain(): DomainState
	{
		return $this->domain;
	}

	public function withDomain(DomainState $domain): self
	{
		return new self($this->vars, $domain, $this->locals);
	}

	/**
	 * @return array<string, true>
	 */
	public function local(string $activation, string $name): array
	{
		return $this->locals[$activation][$name] ?? [];
	}

	/**
	 * @return array<string, array<string, true>>
	 */
	public function locals(string $activation): array
	{
		return $this->locals[$activation] ?? [];
	}

	/**
	 * @param array<string, true> $ids
	 */
	public function withLocal(string $activation, string $name, array $ids): self
	{
		if (($this->locals[$activation][$name] ?? []) === $ids) {
			return $this;
		}

		$locals = $this->locals;
		if ($ids === []) {
			unset($locals[$activation][$name]);
			if ($locals[$activation] === []) {
				unset($locals[$activation]);
			}
		} else {
			$locals[$activation][$name] = $ids;
		}

		return new self($this->vars, $this->domain, $locals);
	}

	public function withoutActivation(string $activation): self
	{
		if (!isset($this->locals[$activation])) {
			return $this;
		}

		$locals = $this->locals;
		unset($locals[$activation]);

		return new self($this->vars, $this->domain, $locals);
	}

	public function localsKey(string $activation): string
	{
		return $this->localsKeys[$activation] ??= isset($this->locals[$activation])
			? serialize($this->locals[$activation])
			: '';
	}

	public function joinedWith(self $other, string $reason): self
	{
		return new self(
			$this->vars,
			$this->domain->joinedWith($other->domain, $reason),
			self::unionLocals($this->locals, $other->locals),
		);
	}

	/**
	 * @param array<string, array<string, array<string, true>>> $left
	 * @param array<string, array<string, array<string, true>>> $right
	 * @return array<string, array<string, array<string, true>>>
	 */
	public static function unionLocals(array $left, array $right): array
	{
		if ($left === $right) {
			return $left;
		}

		foreach ($right as $activation => $names) {
			foreach ($names as $name => $ids) {
				$left[$activation][$name] = ($left[$activation][$name] ?? []) + $ids;
			}
		}

		return $left;
	}

}
