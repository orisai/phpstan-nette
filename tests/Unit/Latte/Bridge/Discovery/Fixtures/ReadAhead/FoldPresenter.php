<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Discovery\Fixtures\ReadAhead;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class FoldPresenter extends Presenter
{

	public function renderDefault(): void
	{
		$this->template->name = $this['form']['name']->getValue();
		$this->template->setFile(__DIR__ . '/templates/Fold/default.latte');
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}
