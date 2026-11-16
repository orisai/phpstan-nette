<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use OriPhpstan\Nette\Latte\Locator\LocatedTemplates;
use OriPhpstan\Nette\Latte\Locator\LocatorCall;
use OriPhpstan\Nette\Latte\Locator\TemplateLocator;

final class LocatedMailerLocator implements TemplateLocator
{

	public function getCalls(): array
	{
		return [LocatedMailerReplica::class . '::createMessage'];
	}

	public function locate(LocatorCall $call): LocatedTemplates
	{
		$call->dependsOnFile(__DIR__ . '/LocatedMailerReplica.php');

		return new LocatedTemplates([__DIR__ . '/' . $call->getStringArgument(0) . '.latte'], 1, true);
	}

}
