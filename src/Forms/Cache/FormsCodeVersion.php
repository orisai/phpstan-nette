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
	 * Every area the Forms code can load (CodeVersionSaltReachTest). It is not the Forms tree alone:
	 * component-model machinery the walk consumes lives outside it, and a cache keyed on the Forms
	 * digest would keep serving entries an edit to that machinery has invalidated. Adding an area costs
	 * a single full invalidation.
	 */
	public const SALTED_PACKAGES = [
		'Component/Adds',
		'Component/ComponentTracingCodeVersion.php',
		'Component/Model',
		'Component/Shape',
		'Component/Tree',
		'Component/Type',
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

	// The declared paths decide which files count as project code: ContainerModel's vendor-method
	// gates, the registrar convention check and the index containment gate all branch on
	// AnalysedPaths::isAnalysed(), and the shapes derived under one answer persist under content-only
	// keys. Normalised so a reordered, duplicated or symlinked declaration of the same universe
	// shares one store.

	/**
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

	// Serialized Type layouts change across phpstan/phpstan releases, so a persisted entry
	// built by one installed version must not be served to another.
	private static function phpstanVersion(): string
	{
		if (self::$phpstanVersion !== null) {
			return self::$phpstanVersion;
		}

		return self::$phpstanVersion = NetteInstalledVersions::get()->getVersion('phpstan/phpstan') ?? '';
	}

}
