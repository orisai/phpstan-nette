<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomReplicatorContainer;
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

		$form = new ApplicationForm();
		$this->addOther($form);
		$row = $form['other'][$id];
		dumpType($row); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
		$form->onSuccess[] = static function (ApplicationForm $f) use ($id): void {
			dumpType($f['other'][$id]['x']); // => Nette\Forms\Controls\TextInput
		};
	}

	protected function createComponentHelper(): ApplicationForm
	{
		$form = new ApplicationForm();
		$this->addRows($form);

		return $form;
	}

	protected function createComponentNewed(): ApplicationForm
	{
		$form = new ApplicationForm();
		$this->addOther($form);
		$form['rows'] = new CustomReplicatorContainer(static function (FormContainer $c): void {
			$c->addText('x');
		});

		return $form;
	}

	private function addRows(ApplicationForm $form): void
	{
		$form->addDynamic('rows', static function (FormContainer $c): void {
			$c->addText('x');
		});
	}

	private function addOther(ApplicationForm $form): void
	{
		$rows = new CustomReplicatorContainer(static function (FormContainer $c): void {
			$c->addText('x');
		});
		$form->addComponent($rows, 'other');
	}

}

final class MUnheldRowsFactory
{

	public function create(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addDynamic('rows', static function (FormContainer $c): void {
			$c->addText('x');
		});

		return $form;
	}

}
