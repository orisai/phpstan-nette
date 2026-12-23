<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Trace\Support\SourceTreeDigest;
use function dirname;
use function sha1;

final class LatteFormsCodeVersion
{

	/** Every source area the bridge code can load. */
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
		'NetteTracing',
		'Support',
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

		$roots['Tracing'] = SourceTreeDigest::traceSources();

		return SourceTreeDigest::of($roots);
	}

}
