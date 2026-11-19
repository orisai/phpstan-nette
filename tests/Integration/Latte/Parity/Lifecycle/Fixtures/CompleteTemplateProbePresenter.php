<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle\Fixtures;

use Nette\Application\UI\Presenter;
use Nette\Application\UI\Template;

final class CompleteTemplateProbePresenter extends Presenter
{

	public function renderDefault(): void
	{
		$this->template->setFile(__DIR__ . '/templates/custom.latte');
	}

	protected function completeTemplate(Template $template): void
	{
		parent::completeTemplate($template);
		$template->completed = 1;
	}

}
