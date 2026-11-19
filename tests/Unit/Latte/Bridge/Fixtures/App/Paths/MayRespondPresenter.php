<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * @property-read DefaultTemplate $template
 */
final class MayRespondPresenter extends Presenter
{

	public function actionCanonical(): void
	{
		$this->canonicalize();
		$this->template->after = 1;
	}

	public function actionModified(): void
	{
		$this->lastModified(null);
		$this->template->after = 1;
	}

	public function actionRestored(): void
	{
		$this->restoreRequest('key');
		$this->template->after = 1;
	}

}
