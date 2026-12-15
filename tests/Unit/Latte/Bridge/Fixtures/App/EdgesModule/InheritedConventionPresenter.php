<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\EdgesModule;

use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\OutsideConventionPresenter;

/** A file named by a method of a parent outside the application, and by a method the class does not have. */
final class InheritedConventionPresenter extends OutsideConventionPresenter
{

	public function actionDefault(): void
	{
		$this->template->setFile($this->templatePath());
	}

	public function actionMissing(): void
	{
		$this->template->setFile($this->missingPath());
	}

}
