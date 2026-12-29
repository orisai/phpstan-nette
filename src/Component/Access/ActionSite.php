<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PhpParser\Node\Expr;

/**
 * What an expression or a statement does with a component, as it is written.
 */
final class ActionSite
{

	public const CHILD = 'child';

	public const METHOD = 'method';

	public const PROPERTY = 'property';

	/** @var self::* */
	private string $kind;

	/** @var Action::*|null */
	private ?string $action;

	private Expr $receiver;

	private string $member;

	private bool $named;

	private ?Expr $name;

	private ?Expr $added;

	private ?Expr $read;

	/**
	 * @param self::* $kind
	 * @param Action::*|null $action null where it only shows or asks something
	 * @param string $member the method or property, empty for a child
	 * @param bool $named whether a component inside the receiver is meant
	 * @param Expr|null $name its name, null where it is not written
	 * @param Expr|null $added the component added
	 * @param Expr|null $read the read of a child
	 */
	public function __construct(
		string $kind,
		?string $action,
		Expr $receiver,
		string $member = '',
		bool $named = false,
		?Expr $name = null,
		?Expr $added = null,
		?Expr $read = null
	)
	{
		$this->kind = $kind;
		$this->action = $action;
		$this->receiver = $receiver;
		$this->member = $member;
		$this->named = $named;
		$this->name = $name;
		$this->added = $added;
		$this->read = $read;
	}

	/**
	 * @return self::*
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	/**
	 * @return Action::*|null
	 */
	public function getAction(): ?string
	{
		return $this->action;
	}

	public function getReceiver(): Expr
	{
		return $this->receiver;
	}

	public function getMember(): string
	{
		return $this->member;
	}

	public function isNamed(): bool
	{
		return $this->named;
	}

	public function getName(): ?Expr
	{
		return $this->name;
	}

	public function getAdded(): ?Expr
	{
		return $this->added;
	}

	public function getRead(): ?Expr
	{
		return $this->read;
	}

}
