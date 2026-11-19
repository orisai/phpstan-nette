<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 */
final class DetectedCsrfPresenter extends Presenter
{

	private bool $forged = false;

	public function actionDefault(): void
	{
		if ($this->forged) {
			$this->template->beforeCsrf = 1;
			$this->detectedCsrf();
		}

		$this->template->shown = 'default';
	}

}
