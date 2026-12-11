<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

// A replicator a method creates and adds without keeping it (no property, no return, a local only), its rows read
// elsewhere by a computed key: the rows are the factory closure's shape wherever the form is read.
final class MUnheldLocalReplicator extends Control
{

	public function go(string $id, MUnheldRowsFactory $factory): void
	{
		dumpType($this['helper']['rows'][$id]['x']); // => Nette\Forms\Controls\TextInput
		dumpType($this['helper']['rows'][$id]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
		dumpType($this['newed']['rows'][$id]['x']); // => Nette\Forms\Controls\TextInput
		$created = $factory->create();
		dumpType($created['rows'][$id]['x']); // => Nette\Forms\Controls\TextInput

		$form = new AppForm();
		$this->addOther($form);
		$row = $form['other'][$id];
		dumpType($row); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
		$form->onSuccess[] = static function (AppForm $f) use ($id): void {
			dumpType($f['other'][$id]['x']); // => Nette\Forms\Controls\TextInput
		};
	}

	protected function createComponentHelper(): AppForm
	{
		$form = new AppForm();
		$this->addRows($form);

		return $form;
	}

	protected function createComponentNewed(): AppForm
	{
		$form = new AppForm();
		$this->addOther($form);
		$form['rows'] = new CustomRepeaterContainer(static function (FormContainer $c): void {
			$c->addText('x');
		});

		return $form;
	}

	private function addRows(AppForm $form): void
	{
		$form->addDynamic('rows', static function (FormContainer $c): void {
			$c->addText('x');
		});
	}

	private function addOther(AppForm $form): void
	{
		$rows = new CustomRepeaterContainer(static function (FormContainer $c): void {
			$c->addText('x');
		});
		$form->addComponent($rows, 'other');
	}

}

final class MUnheldRowsFactory
{

	public function create(): AppForm
	{
		$form = new AppForm();
		$form->addDynamic('rows', static function (FormContainer $c): void {
			$c->addText('x');
		});

		return $form;
	}

}
