<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Support\NamedPath;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function basename;

final class NamedPathTest extends BaseTestCase
{

	public function testAnExistingPath(): void
	{
		self::assertSame(__FILE__, NamedPath::real(__DIR__ . '/../Support/' . basename(__FILE__)));
		self::assertTrue(NamedPath::isPossible(__FILE__));
		self::assertTrue(NamedPath::isFile(__FILE__));
		self::assertFalse(NamedPath::isDirectory(__FILE__));
		self::assertTrue(NamedPath::isDirectory(__DIR__));
	}

	public function testNothingExistsAtAMissingPathAndAtOneHoldingANullByte(): void
	{
		self::assertTrue(NamedPath::isPossible(__DIR__ . '/missing'));
		self::assertFalse(NamedPath::isPossible(__FILE__ . "\0"));
		foreach ([__DIR__ . '/missing', __FILE__ . "\0", __DIR__ . "\0"] as $path) {
			self::assertNull(NamedPath::real($path));
			self::assertFalse(NamedPath::isFile($path));
			self::assertFalse(NamedPath::isDirectory($path));
		}
	}

}
