<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration\Fixtures\Locator;

use OriPhpstan\Nette\Latte\Locator\LocatedTemplates;
use OriPhpstan\Nette\Latte\Locator\LocatorCall;
use OriPhpstan\Nette\Latte\Locator\TemplateLocator;
use function dirname;

// A mail manager's own rule, shared as code: createMessage('name', $params) renders mail/<name>.latte next to the
// caller through the template factory, which adds $brand to every message; a name it cannot read is any template of
// that directory.
final class MailTemplateLocator implements TemplateLocator
{

	public function getCalls(): array
	{
		return ['Vendorlike\Mail\MailManager::createMessage', 'Vendorlike\Mail\MailManager::createRaw'];
	}

	public function locate(LocatorCall $call): ?LocatedTemplates
	{
		if ($call->getMethod() === 'Vendorlike\Mail\MailManager::createRaw') {
			return null;
		}

		$directory = dirname($call->getCallerFile()) . '/mail';
		$name = $call->getStringArgument(0);
		if ($name === null) {
			$call->dependsOnDirectoryListing($directory);

			return new LocatedTemplates([$directory . '/*.latte'], 1, true, ['brand']);
		}

		return new LocatedTemplates([$directory . '/' . $name . '.latte'], 1, true, ['brand']);
	}

}
