<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use OriPhpstan\Trace\Support\SourceTreeDigest;
use function dirname;
use function sha1;

final class ComponentTracingCodeVersion
{

	// Every area the component tree's trace and the resolution of an append can load (CodeVersionSaltReachTest).
	public const SALTED_PACKAGES = ['Component', 'Configuration', 'NetteTracing', 'Support'];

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
