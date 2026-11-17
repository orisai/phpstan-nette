<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing;

use Nette\Application\UI\Control;
use OriPhpstan\Nette\NetteTracing\SmartObjectEvents;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\VendorBoundary;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\NetteTracing\Fixtures\EventsReplica;
use function assert;

/**
 * SmartObjectEvents reads `$object->onChange(...)` as running the handlers of the public `$onChange` property with the
 * arguments given, as nette/utils' SmartObject::__call() does.
 */
final class SmartObjectEventsParityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAnEventRunsEveryHandlerWithTheArgumentsGiven(): void
	{
		$object = new EventsReplica();
		$object->onChange[] = static function (string $value) use ($object): void {
			$object->seen[] = 'outside:' . $value;
		};
		$object->onChange('x');

		self::assertSame(['own:x', 'outside:x'], $object->seen);
	}

	public function testTheModelNamesTheSameEventsAndTheHandlersTheClassAppends(): void
	{
		$events = $this->events();
		$class = self::createReflectionProvider()->getClass(EventsReplica::class);

		self::assertTrue($events->isEvent($class, 'onChange'));
		self::assertFalse($events->isEvent($class, 'on_snake'), 'ObjectHelpers takes names from onA up to on_');
		self::assertFalse($events->isEvent($class, 'seen'));
		self::assertCount(1, $events->handlers($class, 'onChange'));
		self::assertTrue($events->isEvent(self::createReflectionProvider()->getClass(Control::class), 'onAnchor'));
	}

	private function events(): SmartObjectEvents
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);

		return new SmartObjectEvents(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			new VendorBoundary(static fn (string $file): bool => true),
		);
	}

}
