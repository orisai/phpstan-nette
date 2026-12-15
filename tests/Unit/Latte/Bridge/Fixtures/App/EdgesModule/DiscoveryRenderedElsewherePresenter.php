<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\EdgesModule;

use Nette\Application\UI\Presenter;

/** A file the action overwrites is chosen where a path of the same view renders it, never where another view's does. */
final class DiscoveryRenderedElsewherePresenter extends Presenter
{

	public bool $table = false;

	public function actionDefault(): void
	{
		$this->template->setFile(__DIR__ . '/../discoveryOverwritten.latte');
		$this->template->setFile(__DIR__ . '/../discoveryTwoTemplateTable.latte');
	}

	public function actionOther(): void
	{
		$this->template->setFile(__DIR__ . '/../discoveryOverwritten.latte');
	}

	public function actionAlternative(): void
	{
		$this->template->setFile(__DIR__ . '/../discoveryBranch.latte');
		$this->template->setFile(
			$this->table ? __DIR__ . '/../discoveryBranch.latte' : __DIR__ . '/../discoveryTwoTemplatePrimary.latte',
		);
	}

}
