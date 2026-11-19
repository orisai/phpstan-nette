<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

use Nette\Application\UI\Presenter;
use Nette\Application\UI\Template;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 */
final class CompleteTemplatePresenter extends Presenter
{

	public function renderDefault(): void
	{
		$this->template->shown = 'default';
	}

	protected function completeTemplate(Template $template): void
	{
		parent::completeTemplate($template);
		$template->completed = 1;
	}

}
