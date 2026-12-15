<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App;

use Nette\Application\UI\Presenter;

final class FactoryVarsActionTemplatePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->template->quiet = 'silent';
	}

}
