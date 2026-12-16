<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

/**
 * A part of what a method tag tells a caller, and the direction it flows in.
 */
final class TagPart
{

	public const Output = 'output';

	public const Input = 'input';

	public const Invariant = 'invariant';

	private string $name;

	/** @var self::Output|self::Input|self::Invariant */
	private string $direction;

	/**
	 * @param self::Output|self::Input|self::Invariant $direction output: an override may narrow it; input: an override
	 *     may widen it; invariant: an override keeps it
	 */
	public function __construct(string $name, string $direction)
	{
		$this->name = $name;
		$this->direction = $direction;
	}

	public function getName(): string
	{
		return $this->name;
	}

	/**
	 * @return self::Output|self::Input|self::Invariant
	 */
	public function getDirection(): string
	{
		return $this->direction;
	}

}
