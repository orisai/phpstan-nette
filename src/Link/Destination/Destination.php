<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Destination;

/**
 * A link destination as nette/application reads it: an action of a presenter, a signal of a component or an alias.
 */
final class Destination
{

	public const ACTION = 'action';

	public const SIGNAL = 'signal';

	public const ALIAS = 'alias';

	/** @var self::* */
	private string $kind;

	private ?string $presenter;

	private ?string $action;

	private ?string $componentPath;

	private ?string $signal;

	private ?string $alias;

	private bool $query;

	/**
	 * @param self::* $kind
	 */
	private function __construct(
		string $kind,
		?string $presenter,
		?string $action,
		?string $componentPath,
		?string $signal,
		?string $alias,
		bool $query
	)
	{
		$this->kind = $kind;
		$this->presenter = $presenter;
		$this->action = $action;
		$this->componentPath = $componentPath;
		$this->signal = $signal;
		$this->alias = $alias;
		$this->query = $query;
	}

	/**
	 * @param string|null $presenter null for the current presenter, else the name as written (absolute with a leading `:`)
	 * @param string|null $action null for `this`, '' for the default action
	 */
	public static function action(?string $presenter, ?string $action, bool $query): self
	{
		return new self(self::ACTION, $presenter, $action, null, null, null, $query);
	}

	/**
	 * @param string $componentPath the subcomponent as written (`:` or `-` separated), '' for the linking component
	 * @param string $signal `this` for no signal
	 */
	public static function signal(string $componentPath, string $signal, bool $query): self
	{
		return new self(self::SIGNAL, null, null, $componentPath, $signal, null, $query);
	}

	public static function alias(string $alias, bool $query): self
	{
		return new self(self::ALIAS, null, null, null, null, $alias, $query);
	}

	/**
	 * @return self::*
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	public function getPresenter(): ?string
	{
		return $this->presenter;
	}

	public function getAction(): ?string
	{
		return $this->action;
	}

	public function getComponentPath(): ?string
	{
		return $this->componentPath;
	}

	public function getSignal(): ?string
	{
		return $this->signal;
	}

	public function getAlias(): ?string
	{
		return $this->alias;
	}

	/** Whether a query string in the destination replaces the passed arguments. */
	public function hasQuery(): bool
	{
		return $this->query;
	}

	/**
	 * A stable rendering for tests and messages.
	 */
	public function describe(): string
	{
		switch ($this->kind) {
			case self::ACTION:
				return 'action ' . ($this->presenter ?? '<current>') . ':' . ($this->action ?? '<this>')
					. ($this->query ? ' ?query' : '');
			case self::SIGNAL:
				return 'signal ' . ($this->componentPath === '' ? '<self>' : $this->componentPath) . ':' . $this->signal
					. ($this->query ? ' ?query' : '');
			default:
				return 'alias ' . $this->alias . ($this->query ? ' ?query' : '');
		}
	}

}
