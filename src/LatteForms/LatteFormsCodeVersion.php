<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Support\SourceTreeDigest;
use function sha1;

final class LatteFormsCodeVersion
{

	private static ?string $version = null;

	public static function get(): string
	{
		return self::$version ??= sha1(self::filesDigest());
	}

	public static function filesDigest(): string
	{
		return SourceTreeDigest::of(['LatteForms' => __DIR__]);
	}

}
