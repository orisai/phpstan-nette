<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use function strpos;
use function substr;

/**
 * A renderer that is not a class: a PHP file whose top-level statements and functions render templates, named by its
 * path as the discovery store names files, a name no class can have.
 */
final class ScriptUnit
{

	private function __construct()
	{
	}

	public static function is(string $renderer): bool
	{
		return strpos($renderer, '/') !== false || substr($renderer, -4) === '.php';
	}

}
