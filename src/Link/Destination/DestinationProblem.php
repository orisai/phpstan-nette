<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Destination;

/**
 * Why nette/application refuses a destination before it looks at any class.
 */
final class DestinationProblem
{

	/** The destination does not parse, or names no presenter or signal. */
	public const INVALID = 'invalidDestination';

	/** A component other than a presenter names a presenter: its every destination is a signal. */
	public const COMPONENT_LINKS_PRESENTER = 'componentLinksPresenter';

	/** @var self::INVALID|self::COMPONENT_LINKS_PRESENTER */
	private string $kind;

	private string $message;

	/**
	 * @param self::INVALID|self::COMPONENT_LINKS_PRESENTER $kind
	 */
	public function __construct(string $kind, string $message)
	{
		$this->kind = $kind;
		$this->message = $message;
	}

	/**
	 * @return self::INVALID|self::COMPONENT_LINKS_PRESENTER
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	public function getMessage(): string
	{
		return $this->message;
	}

}
