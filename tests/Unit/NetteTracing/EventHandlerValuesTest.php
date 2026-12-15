<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing;

use OriPhpstan\Nette\NetteTracing\EventHandlerValues;
use PHPUnit\Framework\TestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

final class EventHandlerValuesTest extends TestCase
{

	use VersionGroupGate;

	public function testAStoredKeyIsValuedByItsClassAndEvent(): void
	{
		$values = new EventHandlerValues([]);
		$key = $values->keyFromResultCache($values->keyToResultCache(EventHandlerValues::key('App\Foo', 'onLoad')));

		self::assertSame(EventHandlerValues::of([], 'App\Foo', 'onLoad'), $values->getValue($key));
		self::assertNotSame('', $values->getValue($key));
	}

	public function testAStoredKeyNamingNoEventHasNoValue(): void
	{
		self::assertSame('', (new EventHandlerValues([]))->getValue('App\Foo'));
	}

}
