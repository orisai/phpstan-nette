<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssertPhp81;

enum Suit: string
{

	case Hearts = 'hearts';

	case Spades = 'spades';

	case Clubs = 'clubs';

	public const PICKED = [self::Hearts, self::Clubs];

	private const CAPTIONS = ['hearts' => 'h', 'spades' => 's', 'clubs' => 'c'];

	private const SHORT = 'sp';

	public function label(): string
	{
		return match ($this) {
			self::Hearts => 'red',
			Suit::Spades, self::Clubs => 'black',
		};
	}

	public function code(): string
	{
		switch ($this) {
			case self::Hearts:
				return 'he';
			case self::Spades:
				return self::SHORT;
			default:
				return 'cl';
		}
	}

	public function caption(): string
	{
		return self::CAPTIONS[$this->value];
	}

	/**
	 * @return 'x'|'y'
	 */
	public function opaque(): string
	{
		return $this === self::Hearts ? 'x' : 'y';
	}

	/**
	 * @return array{Suit::Hearts, Suit::Spades}
	 */
	public static function shaped(): array
	{
		return [self::Hearts, self::Spades];
	}

	/**
	 * @return list<Suit>
	 */
	public static function listed(): array
	{
		return [self::Hearts, self::Spades];
	}

}
