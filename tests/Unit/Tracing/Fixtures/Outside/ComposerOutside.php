<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Outside;

use stdClass;

final class ComposerOutside
{

	/**
	 * @param mixed $value
	 */
	public static function followed($value): void
	{
		mark('followed');
	}

	/**
	 * @param mixed $value
	 */
	public static function modelled($value): void
	{
		mark('modelled');
	}

	/**
	 * @param mixed $value
	 */
	public static function constructed($value): object
	{
		return new ComposerOutside();
	}

	/**
	 * @param mixed $value
	 */
	public static function chain1($value): void
	{
		self::chain2($value);
	}

	/**
	 * @param mixed $value
	 */
	public static function chain2($value): void
	{
		self::chain3($value);
	}

	/**
	 * @param mixed $value
	 */
	public static function chain3($value): void
	{
		self::chain4($value);
	}

	/**
	 * @param mixed $value
	 */
	public static function chain4($value): void
	{
		self::chain5($value);
	}

	/**
	 * @param mixed $value
	 */
	public static function chain5($value): void
	{
		self::chain6($value);
	}

	/**
	 * @param mixed $value
	 */
	public static function chain6($value): void
	{
		self::chain7($value);
	}

	/**
	 * @param mixed $value
	 */
	public static function chain7($value): void
	{
		self::chain8($value);
	}

	/**
	 * @param mixed $value
	 */
	public static function chain8($value): void
	{
		self::chain9($value);
	}

	/**
	 * @param mixed $value
	 */
	public static function chain9($value): void
	{
		self::chain10($value);
	}

	/**
	 * @param mixed $value
	 */
	public static function chain10($value): void
	{
		self::chain11($value);
	}

	/**
	 * @param mixed $value
	 */
	public static function chain11($value): void
	{
		mark('deepest');
	}

	public static function make(): object
	{
		return new stdClass();
	}

	/**
	 * @return list<object>
	 */
	public static function items(): array
	{
		return [new stdClass()];
	}

}
