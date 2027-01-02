<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures;

use const DIRECTORY_SEPARATOR;
use const PHP_VERSION;

final class ConstantPaths extends ConstantPathsParent
{

	public const WORD = 'part.latte';

	public const DIR = __DIR__;

	public const FILE = self::DIR . '/' . self::WORD;

	public const SEPARATED = ConstantPaths::DIR . DIRECTORY_SEPARATOR;

	public const INHERITED = parent::NAME . __DIR__;

	public const AT_RUNTIME = self::DIR . PHP_VERSION;

	public const MISSING = __DIR__ . MissingPaths::NAME;

	public const NUMBER = 1;

	public const LOOP = self::LOOP . __DIR__;

}
