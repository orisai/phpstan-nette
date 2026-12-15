<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Locator;

use ArrayIterator;
use Iterator;
use OriPhpstan\Nette\Latte\Locator\LocatedTemplates;
use OriPhpstan\Nette\Latte\Locator\LocatorCall;
use OriPhpstan\Nette\Latte\Locator\TemplateLocator;
use OriPhpstan\Nette\Latte\Locator\TemplateLocators;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class TemplateLocatorsTest extends BaseTestCase
{

	/** A listed class matches the methods its descendants declare; a class that does not exist matches nothing. */
	public function testAMethodMatchesTheLocatorOfItsClassOrAnAncestor(): void
	{
		$locator = new class implements TemplateLocator {

			public function getCalls(): array
			{
				return ['Missing\Mailer::current', Iterator::class . '::current'];
			}

			public function locate(LocatorCall $call): ?LocatedTemplates
			{
				return null;
			}

		};
		$locators = new TemplateLocators([$locator]);

		self::assertSame(
			[$locator, Iterator::class . '::current'],
			$locators->forMethod(new ReflectionMethod(ArrayIterator::class, 'current')),
		);
		self::assertNull($locators->forMethod(new ReflectionMethod(ArrayIterator::class, 'key')));
	}

}
