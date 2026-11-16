<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside;

use Nette\Bridges\ApplicationLatte\Template;

final class OutsideChain
{

	public static function a1(Template $template): void
	{
		self::a2($template);
	}

	public static function a2(Template $template): void
	{
		self::a3($template);
	}

	public static function a3(Template $template): void
	{
		self::a4($template);
	}

	public static function a4(Template $template): void
	{
		self::a5($template);
	}

	public static function a5(Template $template): void
	{
		self::a6($template);
	}

	public static function a6(Template $template): void
	{
		self::a7($template);
	}

	public static function a7(Template $template): void
	{
		self::a8($template);
	}

	public static function a8(Template $template): void
	{
		self::a9($template);
	}

	public static function a9(Template $template): void
	{
		self::a10($template);
	}

	public static function a10(Template $template): void
	{
		self::a11($template);
	}

	public static function a11(Template $template): void
	{
		$template->deep = 1;
	}

}
