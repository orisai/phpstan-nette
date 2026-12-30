<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use Generator;
use OriPhpstan\Nette\Dic\Cache\ContainerValueExtension;
use OriPhpstan\Nette\Latte\Cache\LatteRenderFactsValueExtension;
use OriPhpstan\Nette\LatteLink\ActionPageValueExtension;
use OriPhpstan\Nette\Link\LinkValueExtension;
use OriPhpstan\Nette\NetteTracing\EventHandlerValues;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function preg_match;

/**
 * The key of a value a file depends on is valid UTF-8 whatever it names, or PHPStan's main process asks for another.
 */
final class SentValueKeysTest extends BaseTestCase
{

	/**
	 * @dataProvider provideKeys
	 */
	public function testTheKeyIsPrintable(string $key, string $other): void
	{
		self::assertSame(1, preg_match('~~u', $key));
		self::assertNotSame($other, $key);
	}

	/**
	 * @return Generator<string, array{string, string}>
	 */
	public function provideKeys(): Generator
	{
		yield 'a container question' => [
			ContainerValueExtension::key('getServiceType', ["a\xE9"]),
			ContainerValueExtension::key('getServiceType', ["a\xE8"]),
		];

		yield 'the class of a presenter' => [
			LinkValueExtension::classKey("A\xE9"),
			LinkValueExtension::classKey("A\xE8"),
		];

		yield 'the name of a presenter' => [LinkValueExtension::nameKey("A\xE9"), LinkValueExtension::nameKey("A\xE8")];

		yield 'a link alias' => [LinkValueExtension::aliasKey("a\xE9"), LinkValueExtension::aliasKey("a\xE8")];

		yield 'a page of an action' => [
			ActionPageValueExtension::key('A', 'b', "c\xE9"),
			ActionPageValueExtension::key('A', 'b', "c\xE8"),
		];

		yield 'the render facts of a class' => [
			LatteRenderFactsValueExtension::sitelessKey("A\xE9"),
			LatteRenderFactsValueExtension::sitelessKey("A\xE8"),
		];

		yield 'the handlers of an event' => [
			EventHandlerValues::key("A\xE9", "onB\xE9"),
			EventHandlerValues::key("A\xE9", "onB\xE8"),
		];
	}

}
