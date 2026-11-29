<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\ReplicatorRows\Kdyby3;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

// Iterating a replicator's getComponents() yields its rows and its own children (nette/component-model 4, where any
// argument throws and the call keeps its declared type).
final class ReplicatorGetComponentsRows4 extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$rows = $form->addDynamic('rep', static function (FormContainer $c): void {
			$c->addText('x');
		});
		$rows->addSubmit('add');
		$form->onAnchor[] = static function () use ($form, $rows): void {
			foreach ($form['rep']->getComponents() as $row) {
				dumpType($row); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSubmitButton|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
			}

			foreach ($rows->getComponents() as $row) {
				dumpType($row); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSubmitButton|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
			}
		};
		$plain = $form->addContainer('plain');
		$plain->addText('y');

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['rep']->getComponents()); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSubmitButton|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
		dumpType($this['form']['plain']->getComponents()); // => array<int|string, Nette\Forms\Controls\TextInput>
	}

}
