<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;
use function assert;

final class BranchFilesPresenter extends Presenter
{

	public bool $scenario = false;

	public int $which = 0;

	public function actionRead(): void
	{
		$template = $this->createTemplate();
		assert($template instanceof Template);
		if ($this->scenario) {
			$template->setFile(__DIR__ . '/branch-files/scenario.latte');
			$template->scenario = 'scenario';
		} else {
			$template->setFile(__DIR__ . '/branch-files/project.latte');
			$template->project = 'project';
		}

		$template->lang = 'cs';
		$this->getPayload()->result = (string) $template;
		$this->sendPayload();
	}

	public function actionMany(): void
	{
		$template = $this->createTemplate();
		assert($template instanceof Template);
		switch ($this->which) {
			case 1:
				$template->setFile(__DIR__ . '/branch-files/many1.latte');
				$template->only1 = 1;

				break;
			case 2:
				$template->setFile(__DIR__ . '/branch-files/many2.latte');
				$template->only2 = 2;

				break;
			case 3:
				$template->setFile(__DIR__ . '/branch-files/many3.latte');
				$template->only3 = 3;

				break;
			case 4:
				$template->setFile(__DIR__ . '/branch-files/many4.latte');
				$template->only4 = 4;

				break;
			case 5:
				$template->setFile(__DIR__ . '/branch-files/many5.latte');
				$template->only5 = 5;

				break;
			case 6:
				$template->setFile(__DIR__ . '/branch-files/many6.latte');
				$template->only6 = 6;

				break;
			case 7:
				$template->setFile(__DIR__ . '/branch-files/many7.latte');
				$template->only7 = 7;

				break;
			case 8:
				$template->setFile(__DIR__ . '/branch-files/many8.latte');
				$template->only8 = 8;

				break;
			case 9:
				$template->setFile(__DIR__ . '/branch-files/many9.latte');
				$template->only9 = 9;

				break;
		}

		$this->getPayload()->result = (string) $template;
		$this->sendPayload();
	}

}
