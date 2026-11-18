<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Template;

// The ancestor's createTemplate() it overrides without calling it never runs (TemplateClassParityTest), nor does a
// static method nothing calls.
final class DeadOverrideControl extends DeadOverrideBaseControl
{

	protected function createTemplate(?string $class = null): Template
	{
		return Control::createTemplate();
	}

	public static function unused(): Template
	{
		$template = TemplateClassChannelTargetThree::create();

		return $template;
	}

	public function render(): void
	{
		$this->template->render(__DIR__ . '/dead-override.latte');
	}

}
