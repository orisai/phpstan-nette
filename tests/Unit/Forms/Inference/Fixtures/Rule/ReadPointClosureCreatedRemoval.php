<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

// A removal inside a closure that is only created between the add and the read still ends the proof, as if it ran there:
// the read point does not yet tell a closure created from one called (conservative). A helper's own add is all that
// proves the name, as the form it is handed holds it on some paths only.
final class ReadPointClosureCreatedRemoval extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function succeeded(Form $form): void
	{
		$this->fill($form);
		$this->fillAndRemoveLater($form);
	}

	private function fill(Form $form): void
	{
		$form->addText('kept');
		$form['kept']->getValue();
	}

	private function fillAndRemoveLater(Form $form): void
	{
		$input = $form->addText('removed');
		$form->onSuccess[] = static function () use ($form, $input): void {
			$form->removeComponent($input);
		};
		$form['removed']->getValue();
	}

}
