<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class StateReadingPresenter extends Presenter
{

	public string $fromState = '';

	public function actionShow(): void
	{
	}

	/**
	 * @param array<string, mixed> $params
	 */
	public function loadState(array $params): void
	{
		parent::loadState($params);
		$this->fromState = (string) ($params['fromState'] ?? '');
	}

}
