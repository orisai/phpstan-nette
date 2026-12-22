<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link;

/**
 * What is wrong with a link in one reading of it: one destination, one linking class, one container.
 */
final class LinkFinding
{

	public const DYNAMIC_DESTINATION = 'dynamicDestination';

	public const INVALID_DESTINATION = 'invalidDestination';

	public const COMPONENT_LINKS_PRESENTER = 'componentLinksPresenter';

	public const PRESENTER_NOT_FOUND = 'presenterNotFound';

	public const ALIAS_NOT_FOUND = 'aliasNotFound';

	public const ACTION_NOT_FOUND = 'actionNotFound';

	public const SIGNAL_NOT_FOUND = 'signalNotFound';

	public const TOO_MANY_ARGUMENTS = 'tooManyArguments';

	public const MISSING_ARGUMENT = 'missingArgument';

	public const ARGUMENT_TYPE = 'argumentType';

	public const POSSIBLY_ARGUMENT_TYPE = 'possiblyArgumentType';

	public const POSSIBLY_UNDEFINED_PARAMETER = 'possiblyUndefinedParameter';

	public const IF_CURRENT_NAMED_ARGUMENT = 'ifCurrentNamedArgument';

	/** @var self::* */
	private string $kind;

	private string $message;

	private ?string $tip;

	/**
	 * @param self::* $kind
	 */
	public function __construct(string $kind, string $message, ?string $tip = null)
	{
		$this->kind = $kind;
		$this->message = $message;
		$this->tip = $tip;
	}

	/**
	 * @return self::*
	 */
	public function getKind(): string
	{
		return $this->kind;
	}

	public function getMessage(): string
	{
		return $this->message;
	}

	public function getTip(): ?string
	{
		return $this->tip;
	}

	public function key(): string
	{
		return $this->kind . "\0" . $this->message;
	}

}
