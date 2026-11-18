<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit\Latte3;

use Latte\Engine;
use function array_keys;
use function array_map;

final class Latte3Engines
{

	/**
	 * @return list<string>
	 */
	public static function functionNames(Engine $engine): array
	{
		return array_map('strval', array_keys($engine->getFunctions()));
	}

}
