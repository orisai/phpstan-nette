<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class ReadsSourcePresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->link('Reading:show', ['token' => 'a', 'page' => 2, 'sort' => 'x', 'fromTrait' => 1, 'fromParent' => 1, 'other' => 1]);
		$this->link('OpenReading:show', ['name' => 'a', 'other' => 1]);
		$this->link('WholeReading:show', ['other' => 1]);
	}

	/**
	 * @param mixed $explicit
	 * @param array<mixed> $values
	 * @param int|string $union
	 */
	public function actionMixed($explicit, $implicit, array $values, $union): void
	{
		$this->link('Target:show', ['id' => $explicit]);
		$this->link('Target:show', ['id' => $implicit]);
		$this->link('Target:show', ['id' => $values['id']]);
		$this->link('Target:show', $union);
	}

}
