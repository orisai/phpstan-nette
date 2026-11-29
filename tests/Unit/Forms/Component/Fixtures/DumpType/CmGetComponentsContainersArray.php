<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Nette\Forms\Controls\SubmitButton;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;
use function random_int;

// getComponents() of a traced container yields the union of its children, a container as its shape, and a value
// narrowed from that union by instanceof keeps the shape of each container it may be, so iterating it yields their
// children (component-model 4, where getComponents() takes no arguments).
final class CmGetComponentsContainersArray extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('name');
		$bank = $form->addContainer('bank');
		$bank->addText('account');
		$form->addSubmit('send');
		foreach ($form->getComponents() as $component) {
			if ($component instanceof SubmitButton) {
				continue;
			}

			if ($component instanceof Container) {
				foreach ($component->getComponents() as $cmp) {
					dumpType($cmp); // => Nette\Forms\Controls\TextInput
				}
			}
		}

		return $form;
	}

	protected function createComponentPlain(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('name');
		$bank = $form->addContainer('bank');
		$bank->addText('account');
		$bank->addText('code');
		$address = $form->addContainer('address');
		$address->addText('street');
		$address->addContainer('geo')->addText('lat');
		$form->addSubmit('send');

		return $form;
	}

	protected function createComponentOpen(): ApplicationForm
	{
		$form = new ApplicationForm();
		$open = $form->addContainer('open');
		$open->addText('street');
		$open->addText((string) random_int(1, 9));

		return $form;
	}

	public function go(): void
	{
		$form = $this['plain'];
		dumpType($form->getComponents()); // => array<int|string, Nette\Forms\Controls\TextInput|Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSubmitButton|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{account: string, code: string}|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{street: string, geo: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{lat: string}}>
		dumpType($form['bank']->getComponents()); // => array<int|string, Nette\Forms\Controls\TextInput>
		dumpType($form['address']->getComponents()); // => array<int|string, Nette\Forms\Controls\TextInput|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{lat: string}>
		foreach ($form->getComponents() as $component) {
			if ($component instanceof Container) {
				dumpType($component); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{account: string, code: string}|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{street: string, geo: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{lat: string}}
				dumpType($component->getComponents()); // => array<int|string, Nette\Forms\Controls\TextInput|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{lat: string}>
				foreach ($component->getComponents() as $cmp) {
					dumpType($cmp); // => Nette\Forms\Controls\TextInput|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{lat: string}
				}
			}
		}

		dumpType($this['open']['open']->getComponents()); // => array<int|string, Nette\ComponentModel\IComponent>
	}

}
