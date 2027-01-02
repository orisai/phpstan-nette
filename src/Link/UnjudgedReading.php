<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link;

use function sprintf;

/**
 * A reading of a link the analysis cannot judge, and how the user lets it.
 */
final class UnjudgedReading
{

	public const LINKING_CLASS = 'linkingClassOpaque';

	public const PRESENTER = 'presenterOpaque';

	public const PRESENTER_NAME = 'presenterNameOpaque';

	public const PRESENTER_CLASS = 'presenterClassOpaque';

	public const SUBCOMPONENT_SIGNAL = 'subcomponentSignalOpaque';

	private const ABSOLUTE = 'State the destination absolutely (\':Module:Presenter:action\') to check it.';

	/** @var self::* */
	private string $kind;

	private string $message;

	/** @var list<string> */
	private array $tips;

	private ?string $class;

	private bool $relative;

	/**
	 * @param self::* $kind
	 * @param list<string> $tips
	 */
	private function __construct(
		string $kind,
		string $message,
		array $tips,
		?string $class = null,
		bool $relative = false
	)
	{
		$this->kind = $kind;
		$this->message = $message;
		$this->tips = $tips;
		$this->class = $class;
		$this->relative = $relative;
	}

	/**
	 * A relative destination or an own signal of a class an object of which may be of a subclass.
	 *
	 * @param bool $relative whether the destination is a relative one, which an absolute one replaces
	 */
	public static function linkingClass(string $destination, string $class, bool $relative): self
	{
		return new self(
			self::LINKING_CLASS,
			sprintf(
				'Link destination \'%s\' depends on the class of the object, and an object of %s may be of a subclass: the link is not checked.',
				$destination,
				$class,
			),
			[],
			$class,
			$relative,
		);
	}

	/**
	 * A `{link}` of a template no class is known to render, whose control makes it.
	 */
	public static function control(string $destination): self
	{
		return new self(
			self::LINKING_CLASS,
			sprintf(
				'Link destination \'%s\' is made by the control rendering the template, which is not known: the link is not checked.',
				$destination,
			),
			['Render the template from a presenter or a control, or link a presenter with {plink} and an absolute destination.'],
		);
	}

	/**
	 * A relative destination or a signal of the presenter of a template no presenter is known to render.
	 */
	public static function presenter(string $destination, bool $signal): self
	{
		return new self(
			self::PRESENTER,
			sprintf(
				'Link destination \'%s\' depends on the presenter rendering the template, which is not known: the link is not checked.',
				$destination,
			),
			[
				$signal
					? 'A control\'s template may be rendered under any presenter: link the presenter\'s signal from its own template.'
					: 'A control\'s template may be rendered under any presenter. ' . self::ABSOLUTE,
			],
		);
	}

	/**
	 * A destination relative to the module of a presenter no container's mapping names.
	 */
	public static function presenterName(string $destination, string $class): self
	{
		return new self(
			self::PRESENTER_NAME,
			sprintf(
				'Link destination \'%s\' is relative to the module of %s, to which no presenter mapping gives a name: the link is not checked.',
				$destination,
				$class,
			),
			[
				'No presenter factory maps the class to a presenter name, so Nette does not create it: map the class, '
					. 'name it by a PresenterNaming service, or '
					. 'state the destination absolutely (\':Module:Presenter:action\').',
			],
			$class,
		);
	}

	/**
	 * A presenter whose class the project's presenter factory fails to give.
	 *
	 * @param string $failure the message of the exception the factory threw
	 */
	public static function presenterClass(string $destination, string $presenter, string $failure): self
	{
		return new self(
			self::PRESENTER_CLASS,
			sprintf(
				'Link destination \'%s\' names presenter \'%s\', whose class the presenter factory fails to give: the link is not checked.',
				$destination,
				$presenter,
			),
			[sprintf('The presenter factory of the container threw: %s', $failure)],
		);
	}

	/**
	 * A signal of a subcomponent: grid:sort! or grid-sort!.
	 */
	public static function subcomponentSignal(string $destination, string $path, string $signal): self
	{
		return new self(
			self::SUBCOMPONENT_SIGNAL,
			sprintf(
				'Link destination \'%s\' names a signal of subcomponent \'%s\': the link is not checked.',
				$destination,
				$path,
			),
			[sprintf(
				'Make the link through the subcomponent, $this[\'%s\']->link(\'%s!\'), to check it.',
				$path,
				$signal,
			)],
		);
	}

	/**
	 * The same reading with the reason the classes an object may be of are not known.
	 */
	public function because(string $reason): self
	{
		return new self(
			$this->kind,
			$this->message,
			$this->relative ? [$reason, self::ABSOLUTE] : [$reason],
			$this->class,
			$this->relative,
		);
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

	/**
	 * @return list<string>
	 */
	public function getTips(): array
	{
		return $this->tips;
	}

	/**
	 * The linking class the reading is of, for the readings of a linking class and of a presenter name.
	 */
	public function getClass(): ?string
	{
		return $this->class;
	}

}
