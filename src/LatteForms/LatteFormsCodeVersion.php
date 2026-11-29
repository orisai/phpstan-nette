<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Tracing\Support\SourceTreeDigest;
use function dirname;
use function sha1;

final class LatteFormsCodeVersion
{

	// Every area the bridge code can load (CodeVersionSaltReachTest).
	public const SALTED_PACKAGES = [
		'Component/Adds',
		'Component/ComponentTracingCodeVersion.php',
		'Component/Model',
		'Component/Shape',
		'Component/Tree',
		'Configuration',
		'Forms',
		'Latte',
		'LatteForms',
		'Support',
		'Tracing',
	];

	private static ?string $version = null;

	public static function get(): string
	{
		return self::$version ??= sha1(self::filesDigest());
	}

	public static function filesDigest(): string
	{
		$roots = [];
		foreach (self::SALTED_PACKAGES as $package) {
			$roots[$package] = dirname(__DIR__) . '/' . $package;
		}

		return SourceTreeDigest::of($roots);
	}

}
