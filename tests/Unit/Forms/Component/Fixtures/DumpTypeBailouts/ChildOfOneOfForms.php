<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

final class ChildOfOneOfForms extends Control
{

	public function handleRead(bool $first): void
	{
		$form = $first ? $this['first'] : $this['second'];
		dumpType($form['inner']); // => Nette\Forms\Container{submit: string}|Nette\Forms\Container{}
		dumpType($form['inner']['submit']); // => Nette\Forms\Controls\SubmitButton|Nette\Forms\Controls\TextInput
		dumpType($form['inner-submit']); // => Nette\Forms\Controls\SubmitButton|Nette\Forms\Controls\TextInput
		dumpType($form['only']); // => Nette\Forms\Controls\TextInput
		dumpType($form['nope']); // => *ERROR*
		foreach ([$this['first'], $this['second']] as $each) {
			dumpType($each['inner']['submit']); // => Nette\Forms\Controls\SubmitButton|Nette\Forms\Controls\TextInput
		}
	}

	protected function createComponentFirst(): Form
	{
		$form = new Form();
		$form->addContainer('inner')->addText('submit');
		$form->addText('only');

		return $form;
	}

	protected function createComponentSecond(): Form
	{
		$form = new Form();
		$form->addContainer('inner')->addSubmit('submit');

		return $form;
	}

}
