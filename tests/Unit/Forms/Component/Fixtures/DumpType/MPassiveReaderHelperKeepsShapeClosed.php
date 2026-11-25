<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Nette\Forms\Control as FormControl;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function assert;
use function PHPStan\dumpType;

/**
 * A helper that only reads a child by a dynamic name and returns it, used as the target of a condition,
 * and a bound control used as a condition target, both leave the shape closed and the control typed.
 */
final class MPassiveReaderHelperKeepsShapeClosed extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addSelect('nationality', null, ['CZ' => 'CZ']);
		$has = $form->addRadioList('has', null, ['y' => 'Y', 'n' => 'N']);
		$has->setRequired()->addCondition(Form::Equal, 'y')->toggle('birth');
		$nationality = $this->getControl($form, 'nationality');
		$form->addText('birth')
			->addConditionOn($nationality, Form::Equal, 'CZ')
			->addConditionOn($has, Form::Equal, 'y')
			->setRequired();

		return $form;
	}

	protected function createComponentMutated(): AppForm
	{
		$form = new AppForm();
		$form->addContainer('box');
		$box = $this->getContainer($form, 'box');
		$box->addText('late');

		return $form;
	}

	private function getControl(AppForm $form, string $name): FormControl
	{
		$control = $form[$name];
		assert($control instanceof FormControl); // @phpstan-ignore function.alreadyNarrowedType, instanceof.alwaysTrue

		return $control;
	}

	private function getContainer(AppForm $form, string $name): Container
	{
		$container = $form[$name];
		assert($container instanceof Container); // @phpstan-ignore function.alreadyNarrowedType, instanceof.alwaysTrue

		return $container;
	}

	public function go(): void
	{
		$form = $this['form'];
		dumpType($form->getValues('array')); // => array{nationality: 'CZ'|null, has: 'n'|'y'|null, birth: string}
		$form['nope']->setRequired(); // !! Form component 'nope' does not exist.

		$mutated = $this['mutated'];
		dumpType($mutated->getValues('array')); // => array{box: array{late?: string}, ...<string, mixed>}
	}

}
