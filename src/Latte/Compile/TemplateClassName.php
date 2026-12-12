<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Compile;

use function md5;
use function preg_replace;
use function substr;

final class TemplateClassName
{

	private function __construct()
	{
	}

	public static function forPath(string $projectRelativePath): string
	{
		return 'LatteTpl_' . self::suffix($projectRelativePath);
	}

	// The class a neighbour's dependency edge names: declared by no compiled template, reflected from the template's file
	// without compiling it (LatteTemplateSourceLocator).
	public static function edgeForPath(string $projectRelativePath): string
	{
		return 'LatteEdge_' . self::suffix($projectRelativePath);
	}

	private static function suffix(string $projectRelativePath): string
	{
		$sanitized = preg_replace('~[^A-Za-z0-9_]~', '_', $projectRelativePath);

		return $sanitized . '_' . substr(md5($projectRelativePath), 0, 8);
	}

}
