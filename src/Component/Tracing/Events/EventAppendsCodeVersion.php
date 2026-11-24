<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Tracing\Events;

use OriPhpstan\Nette\Support\SourceTreeDigest;
use function dirname;
use function sha1;

final class EventAppendsCodeVersion
{

	// Every area the resolution of an append can load, the component tree's trace included (CodeVersionSaltReachTest).
	public const SALTED_PACKAGES = ['Component', 'Configuration', 'NetteTracing', 'Support', 'Tracing'];

	private static ?string $version = null;

	public static function get(): string
	{
		return self::$version ??= sha1(self::filesDigest());
	}

	public static function filesDigest(): string
	{
		$roots = [];
		foreach (self::SALTED_PACKAGES as $package) {
			$roots[$package] = dirname(__DIR__, 3) . '/' . $package;
		}

		return SourceTreeDigest::of($roots);
	}

}
