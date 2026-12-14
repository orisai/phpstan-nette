<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Cache;

use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use OriPhpstan\Trace\Support\SourceTreeDigest;
use function dirname;
use function sha1;

final class LatteCodeVersion
{

	/** The source areas the Latte code can load, digested into the cache version. */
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

	/** The shape family id, empty for a Latte line the configuration check rejects. */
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
