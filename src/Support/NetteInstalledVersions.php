<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support;

use OriPhpstan\Nette\Tracing\Support\ProjectInstalledVersions;

// The install this extension belongs to.
final class NetteInstalledVersions
{

	public const PACKAGE = 'orisai/phpstan-nette';

	public static function get(): ProjectInstalledVersions
	{
		return ProjectInstalledVersions::get(self::PACKAGE);
	}

}
