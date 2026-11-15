<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Tracing\Compose;

use function array_key_exists;
use function serialize;

// One path through the traced code: the lifecycle's own variables (an action, a view), which keep two paths
// apart, and the domain's state, which joins.
final class PathState
{

	/** @var array<string, string|null> */
	private array $vars;

	private DomainState $domain;

	private ?string $key = null;

	/**
	 * @param array<string, string|null> $vars
	 */
	public function __construct(array $vars, DomainState $domain)
	{
		$this->vars = $vars;
		$this->domain = $domain;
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

		return new self($vars, $this->domain);
	}

	public function withoutVar(string $name): self
	{
		$vars = $this->vars;
		unset($vars[$name]);

		return new self($vars, $this->domain);
	}

	public function getDomain(): DomainState
	{
		return $this->domain;
	}

	public function withDomain(DomainState $domain): self
	{
		return new self($this->vars, $domain);
	}

	public function joinedWith(self $other, string $reason): self
	{
		return new self($this->vars, $this->domain->joinedWith($other->domain, $reason));
	}

}
