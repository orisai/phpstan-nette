<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

final class PrecisionHomepagePresenter extends PrecisionApplicationBasePresenter
{

	protected function startup(): void
	{
		parent::startup();
		if ($this->getAction() !== 'logout') {
			$this->redirectUrl('/content/main.php');
		}
	}

	public function actionDefault(): void
	{
	}

}
