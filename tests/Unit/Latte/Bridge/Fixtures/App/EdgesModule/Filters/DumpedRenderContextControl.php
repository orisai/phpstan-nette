<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\EdgesModule\Filters;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Filters\FilterHelpers;

/**
 * @property-read DefaultTemplate $template
 */
final class DumpedRenderContextControl extends Control
{

	private TemplateDecorator $decorator;

	public function __construct(TemplateDecorator $decorator)
	{
		$this->decorator = $decorator;
	}

	public function render(bool $loud): void
	{
		$this->template->addFilter('mail', [FilterHelpers::class, 'email']);
		$this->template->addFunction('money', [FilterHelpers::class, 'email']);
		if ($loud) {
			$this->template->addFilter('shout', [FilterHelpers::class, 'email']);
		}

		$this->decorator->decorate($this->template);
		$this->template->render(__DIR__ . '/dumped.latte');
		$this->template->addFilter('late', [FilterHelpers::class, 'email']);
		$this->template->addFunction('lateFunction', [FilterHelpers::class, 'email']);
		$this->template->footer = 'after';
	}

	public function renderFile(string $file): void
	{
		$this->template->render($file);
	}

}
