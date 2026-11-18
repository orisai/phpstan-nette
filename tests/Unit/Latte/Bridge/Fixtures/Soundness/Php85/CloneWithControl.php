<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\Php85;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness\TemplateHolder;

/**
 * @property-read Template $template
 */
final class CloneWithControl extends Control
{

	public function renderHolder(): void
	{
		$holder = new TemplateHolder($this->template);
		$clone = clone($holder, ['template' => $this->template]);
		$clone->template->cloned = 1;
		$this->template->render(__DIR__ . '/../t.latte');
	}

	public function renderTemplate(): void
	{
		$clone = clone($this->template, []);
		$this->template->render(__DIR__ . '/../t.latte');
	}

}
