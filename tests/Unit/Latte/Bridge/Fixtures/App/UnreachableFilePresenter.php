<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * @property-read Template $template
 */
final class UnreachableFilePresenter extends Presenter
{

	public function actionGone(): void
	{
		$this->redirect('this');
		$this->template->setFile(__DIR__ . '/unreachable-file.latte');
	}

}
