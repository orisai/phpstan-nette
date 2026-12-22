<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;
use function in_array;

final class DecidedActionPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		if (
			$this->getParameter('action') === 'import'
			|| in_array($this->getParameter(self::ActionKey), ['print'], true)
		) {
			$this->sendJson(['imported' => true]);
		}
	}

}
