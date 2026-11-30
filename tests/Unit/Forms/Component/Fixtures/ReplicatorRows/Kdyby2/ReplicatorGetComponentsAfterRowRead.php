<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\ReplicatorRows\Kdyby2;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

// A row read by a name in the builder's closure is a row of the replicator, not one of its own children: getComponents()
// in another method yields the rows and the own children, none where it has none (nette/component-model 3.0).
final class ReplicatorGetComponentsAfterRowRead extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addDynamic('rep', static function (FormContainer $c): void {
			$c->addText('x');
		});
		$form->addDynamic('withOwn', static function (FormContainer $c): void {
			$c->addText('x');
		})->addSubmit('add');
		$form->onAnchor[] = static function () use ($form): void {
			dumpType($form['rep'][0]['x']); // => Nette\Forms\Controls\TextInput
			dumpType($form['withOwn'][0]['x']); // => Nette\Forms\Controls\TextInput
		};

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['rep']->getComponents(false, Container::class)); // => Iterator<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
		dumpType($this['form']['rep']->getComponents()); // => Iterator<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
		dumpType($this['form']['withOwn']->getComponents(false, Container::class)); // => Iterator<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
		dumpType($this['form']['withOwn']->getComponents()); // => Iterator<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSubmitButton|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
	}

}
