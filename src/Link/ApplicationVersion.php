<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link;

use OriPhpstan\Nette\Support\NetteInstalledVersions;
use function version_compare;

/**
 * The installed nette/application, whose line decides how links are read.
 */
final class ApplicationVersion
{

	private function __construct()
	{
	}

	public static function get(): string
	{
		return NetteInstalledVersions::get()->getVersion('nette/application') ?? '3.3.0';
	}

	public static function atLeast(string $version): bool
	{
		return version_compare(self::get(), $version, '>=');
	}

	/**
	 * Whether a scalar argument converts to a backed enum case.
	 */
	public static function convertsEnums(): bool
	{
		return self::atLeast('3.3.1');
	}

}
