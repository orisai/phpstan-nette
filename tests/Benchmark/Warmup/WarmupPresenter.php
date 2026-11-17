<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Warmup;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class WarmupPresenter extends Presenter
{

	public function renderDefault(int $id): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/default.latte');
		$this->template->id = $id;
		$this->template->title = 'Warm-up';
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name')->setRequired();
		$address = $form->addContainer('address');
		$address->addText('street');
		$form->addSubmit('save');
		$form->onSuccess[] = static function (Form $form, array $values): void {
		};

		return $form;
	}

}
