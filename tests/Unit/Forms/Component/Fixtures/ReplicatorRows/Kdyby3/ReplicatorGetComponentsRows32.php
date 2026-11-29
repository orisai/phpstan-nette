<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\ReplicatorRows\Kdyby3;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Nette\Forms\Controls\SubmitButton;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

// Iterating a replicator's getComponents() without the deep flag yields its rows and its own children that pass the
// class filter (nette/component-model 3.2, the flag and the filter read by func_get_args()).
final class ReplicatorGetComponentsRows32 extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$rows = $form->addDynamic('rep', static function (FormContainer $c): void {
			$c->addText('x');
		});
		$rows->addSubmit('add');
		$form->onAnchor[] = static function () use ($form, $rows): void {
			foreach ($form['rep']->getComponents(false, Container::class) as $row) {
				dumpType($row); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
				dumpType($row['x']); // => Nette\Forms\Controls\TextInput
			}

			foreach ($rows->getComponents(false, Container::class) as $row) {
				dumpType($row); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
				dumpType($row['x']); // => Nette\Forms\Controls\TextInput
			}
		};
		$plain = $form->addContainer('plain');
		$plain->addText('y');

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['rep']->getComponents(false, Container::class)); // => iterable<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
		dumpType($this['form']['rep']->getComponents()); // => iterable<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSubmitButton|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
		dumpType($this['form']['rep']->getComponents(false, SubmitButton::class)); // => iterable<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSubmitButton>
		dumpType($this['form']['rep']->getComponents(true)); // => Iterator<int|string, Nette\ComponentModel\IComponent>
		dumpType($this['form']['plain']->getComponents(false, Container::class)); // => Iterator<int|string, Nette\ComponentModel\IComponent>
	}

}
