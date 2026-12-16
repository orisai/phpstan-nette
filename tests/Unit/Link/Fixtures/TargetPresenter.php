<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class TargetPresenter extends Presenter
{

	/** @persistent */
	public string $lang = 'en';

	public function actionShow(int $id): void
	{
	}

	public function actionEdit(int $id, string $mode = 'full'): void
	{
	}

	public function actionOptional(int $page = 1): void
	{
	}

	public function renderList(): void
	{
	}

	public function actionLocale(string $lang): void
	{
	}

}
