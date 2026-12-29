<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

/**
 * @orisai-nette-component-scope anyone any
 */
final class PersistentSourcePresenter extends ThemedPresenter
{

	/** @persistent */
	public $lang = 'en';

	/** @persistent */
	public $id;

	public function actionDefault(): void
	{
		$this->terminate();
	}

	public function actionEdit(int $id): void
	{
		$this->terminate();
	}

	public function actionLocale(string $lang): void
	{
		$this->terminate();
	}

	protected function createComponentPager(): PagerControl
	{
		return new PagerControl();
	}

}
