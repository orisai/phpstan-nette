<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Cache;

use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use OriPhpstan\Trace\Support\SourceTreeDigest;
use function dirname;
use function sha1;

final class LatteCodeVersion
{

	// Every area the Latte code can load (CodeVersionSaltReachTest). An area left out here would go on
	// serving entries its own bug fixes never invalidate. A consumer outside Latte writing entries of
	// its own salts their keys itself.
	public const SALTED_PACKAGES = ['Component/Model', 'Component/Shape', 'Configuration', 'DicTracing', 'Latte', 'NetteTracing', 'Support'];

	private static ?string $version = null;

	public static function get(): string
	{
		if (self::$version !== null) {
			return self::$version;
		}

		$installed = NetteInstalledVersions::get();
		$latteVersion = $installed->getVersion('latte/latte') ?? '';
		$formsVersion = $installed->getVersion('nette/forms');

		return self::$version = self::combine(
			self::filesDigest(),
			$installed->getVersion('phpstan/phpstan') ?? '',
			$latteVersion,
			$installed->getVersion('nette/application') ?? '',
			$formsVersion ?? '',
			$installed->getVersion('nette/caching') ?? 'absent',
			self::familyId($latteVersion, $formsVersion),
		);
	}

	public static function combine(
		string $filesDigest,
		string $phpstanVersion,
		string $latteVersion,
		string $applicationVersion,
		string $formsVersion,
		string $cachingVersion,
		string $familyId
	): string
	{
		$serialized = $filesDigest
			. 'phpstan:' . $phpstanVersion . '|'
			. 'latte:' . $latteVersion . '|'
			. 'application:' . $applicationVersion . '|'
			. 'forms:' . $formsVersion . '|'
			. 'caching:' . $cachingVersion . '|'
			. 'family:' . $familyId . '|';

		return sha1($serialized);
	}

	// The cached shapes are the family's (line marker, forms bridge, eliminator pattern set), so the
	// family joins the identity next to the raw versions it is derived from. An unsupported line
	// never compiles a template (LatteConfigurationCheck), but the cache directory is still named before
	// the guard reports.
	private static function familyId(string $latteVersion, ?string $formsVersion): string
	{
		return ShapeFamily::supports($latteVersion) ? ShapeFamily::detect($latteVersion, $formsVersion)->id() : '';
	}

	public static function filesDigest(): string
	{
		$roots = [];
		foreach (self::SALTED_PACKAGES as $package) {
			$roots[$package] = dirname(__DIR__, 2) . '/' . $package;
		}

		$roots['Tracing'] = SourceTreeDigest::traceSources();

		return SourceTreeDigest::of($roots);
	}

}
