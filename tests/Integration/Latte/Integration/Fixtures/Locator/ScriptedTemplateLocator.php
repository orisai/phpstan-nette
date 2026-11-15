<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration\Fixtures\Locator;

use OriPhpstan\Nette\Latte\Locator\LocatedTemplates;
use OriPhpstan\Nette\Latte\Locator\LocatorCall;
use OriPhpstan\Nette\Latte\Locator\TemplateLocator;

// A locator whose rule lives in a script it declares as an input, so editing the rule is an edit of an input file.
final class ScriptedTemplateLocator implements TemplateLocator
{

	private string $script;

	public function __construct(string $script)
	{
		$this->script = $script;
	}

	public function getCalls(): array
	{
		return ['Vendorlike\Mail\MailManager::createMessage'];
	}

	public function locate(LocatorCall $call): ?LocatedTemplates
	{
		$call->dependsOnFile($this->script);
		$rule = require $this->script;

		return $rule($call);
	}

}
