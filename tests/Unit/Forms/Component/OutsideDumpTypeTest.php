<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use function assert;
use function glob;

/** The forms of components other code writes into: what the scope tags say, not what the code does. */
final class OutsideDumpTypeTest extends BatchedDumpTypeTestCase
{

	/** @return list<string> */
	protected static function fixtureFiles(): array
	{
		$files = glob(__DIR__ . '/Fixtures/DumpTypeOutside/*.php');
		assert($files !== false);

		return $files;
	}

	protected static function configFile(): string
	{
		return __DIR__ . '/component-outside.neon';
	}

}
