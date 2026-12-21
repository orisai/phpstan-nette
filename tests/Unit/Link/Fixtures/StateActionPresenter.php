<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class StateActionPresenter extends Presenter
{

	/**
	 * @param array<string, mixed> $params
	 */
	public function loadState(array $params): void
	{
		parent::loadState($params);
		if ($params['action'] === 'old') {
			$this->terminate();
		}
	}

}
