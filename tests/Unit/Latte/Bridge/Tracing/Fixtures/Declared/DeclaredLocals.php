<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing\Fixtures\Declared;

use stdClass;

final class DeclaredLocals
{

	public function later(): void
	{
		$value = new stdClass();
		self::read($value);
		/** @var DeclaredLocals $value */
		$value = self::other();
	}

	public function earlier(): void
	{
		/** @var DeclaredLocals $value */
		$value = self::other();
		self::read($value);
	}

	public function rebound(bool $condition): void
	{
		/** @var DeclaredLocals $value */
		$value = self::other();
		if ($condition) {
			$value = new stdClass();
		}

		self::read($value);
	}

	private static function other(): object
	{
		return new self();
	}

	private static function read(object $value): void
	{
	}

}
