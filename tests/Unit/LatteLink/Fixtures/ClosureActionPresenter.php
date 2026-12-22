<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;
use function array_map;

final class ClosureActionPresenter extends Presenter
{

	protected function startup(): void
	{
		parent::startup();
		array_map(function (int $x): void {
			if ($this->getParameter('action') === 'export') {
				$this->sendJson([$x]);
			}
		}, [1]);
	}

}
