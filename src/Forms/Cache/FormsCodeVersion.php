<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Cache;

use OriPhpstan\Nette\Support\NetteInstalledVersions;
use OriPhpstan\Trace\Support\SourceTreeDigest;
use function array_unique;
use function array_values;
use function dirname;
use function implode;
use function realpath;
use function sha1;
use function sort;
use const SORT_STRING;

final class FormsCodeVersion
{

	/**
	 * Every area the Forms code can load, the component-model machinery outside the Forms tree included.
	 */
	public const SALTED_PACKAGES = [
		'Component',
		'Configuration',
		'Forms',
		'NetteTracing',
		'Support',
	];

	private static ?string $filesDigest = null;

	private static ?string $phpstanVersion = null;

	/** @var array<string, string> */
	private static array $versions = [];

	/**
	 * @param list<string> $analysedPaths
	 */
	public static function get(string $defaultContainerClass, array $analysedPaths = []): string
	{
		$pathsDigest = self::pathsDigest($analysedPaths);
		$memoKey = $defaultContainerClass . '|' . $pathsDigest;
		if (isset(self::$versions[$memoKey])) {
			return self::$versions[$memoKey];
		}

		$serialized = self::filesDigest()
			. 'container:' . $defaultContainerClass . '|'
			. 'paths:' . $pathsDigest . '|'
			. 'phpstan:' . self::phpstanVersion() . '|';

		return self::$versions[$memoKey] = sha1($serialized);
	}

	/**
	 * Digest of the declared paths, which decide what counts as project code; a reordered, duplicated or symlinked
	 * declaration of the same universe shares one store.
	 *
	 * @param list<string> $analysedPaths
	 */
	public static function pathsDigest(array $analysedPaths): string
	{
		$bases = [];
		foreach ($analysedPaths as $path) {
			$real = realpath($path);
			$bases[] = $real === false ? $path : $real;
		}

		$bases = array_values(array_unique($bases));
		sort($bases, SORT_STRING);

		return sha1(implode("\0", $bases));
	}

	public static function filesDigest(): string
	{
		if (self::$filesDigest !== null) {
			return self::$filesDigest;
		}

		$roots = [];
		foreach (self::SALTED_PACKAGES as $package) {
			$roots[$package] = dirname(__DIR__, 2) . '/' . $package;
		}

		$roots['Tracing'] = SourceTreeDigest::traceSources();

		return self::$filesDigest = SourceTreeDigest::of($roots);
	}

	/**
	 * The installed phpstan/phpstan version, whose releases change the serialized Type layouts.
	 */
	private static function phpstanVersion(): string
	{
		if (self::$phpstanVersion !== null) {
			return self::$phpstanVersion;
		}

		return self::$phpstanVersion = NetteInstalledVersions::get()->getVersion('phpstan/phpstan') ?? '';
	}

}
