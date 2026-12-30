<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\ReplicatorRows\Kdyby2;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

// What the code adds to one row, any row may have: the rows share one shape.
final class ReplicatorRowGivenMore extends Control
{

	protected function createComponentLiteral(): AppForm
	{
		$form = $this->form();
		$form['rep'][0]->addText('extra');
		dumpType($form['rep'][0]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{name: string, extra?: string, in: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}}
		dumpType($form['rep'][1]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{name: string, extra?: string, in: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}}

		return $form;
	}

	protected function createComponentComputed(string $row): AppForm
	{
		$form = $this->form();
		$form['rep'][$row]->addText('extra');
		dumpType($form['rep'][0]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{name: string, extra?: string, in: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}}

		return $form;
	}

	protected function createComponentIterated(): AppForm
	{
		$form = $this->form();
		foreach ($form['rep']->getContainers() as $row) {
			$row->addText('extra');
		}

		dumpType($form['rep'][0]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{name: string, extra?: string, in: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}}

		return $form;
	}

	protected function createComponentCreated(): AppForm
	{
		$form = $this->form();
		$form['rep']->createOne()->addText('extra');
		dumpType($form['rep'][0]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{name: string, extra?: string, in: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}}

		return $form;
	}

	protected function createComponentBelow(): AppForm
	{
		$form = $this->form();
		$form['rep'][0]['in']->addText('extra');
		dumpType($form['rep'][0]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{name: string, in: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string, …+unknown(unfollowed_call)}}

		return $form;
	}

	private function form(): AppForm
	{
		$form = new AppForm();
		$form->addDynamic('rep', static function (FormContainer $row): void {
			$row->addText('name');
			$row->addContainer('in')->addText('x');
		});

		return $form;
	}

}
