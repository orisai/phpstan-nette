<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Edges;

use Nette\Application\UI\Presenter;

/** A file the action overwrites is chosen where a path of the same view renders it, never where another view's does. */
final class DiscoveryRenderedElsewherePresenter extends Presenter
{

	public bool $table = false;

	public function actionDefault(): void
	{
		$this->template->setFile(__DIR__ . '/../App/discoveryOverwritten.latte');
		$this->template->setFile(__DIR__ . '/../App/discoveryTwoTemplateTable.latte');
	}

	public function actionOther(): void
	{
		$this->template->setFile(__DIR__ . '/../App/discoveryOverwritten.latte');
	}

	public function actionAlternative(): void
	{
		$this->template->setFile(__DIR__ . '/../App/discoveryBranch.latte');
		$this->template->setFile(
			$this->table ? __DIR__ . '/../App/discoveryBranch.latte' : __DIR__ . '/../App/discoveryTwoTemplatePrimary.latte',
		);
	}

}
