<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug\Forms;

use Kdyby\Replicator\Container as Replicator;
use Nette\Forms\Container;
use Nette\Forms\Form;
use function OriPhpstan\Nette\Tracing\Testing\dumpTrace;

final class FormBuilding
{

	private FormConfigurator $configurator;

	/**
	 * @param list<string> $flags
	 */
	public function create(bool $withEmail, array $flags): Form
	{
		$form = new Form();
		$form->addText('name', 'Name')->setRequired();
		if ($withEmail) {
			$form->addEmail('email');
		} else {
			$form->addHidden('email');
		}

		$this->addAddress($form);
		foreach ($flags as $flag) {
			$form->addCheckbox($flag);
		}

		$extend = static function (Form $form): void {
			$form->addText('late');
		};
		$extend($form);
		$form->onSuccess[] = static function (Form $form): void {
			$form->addText('submitted');
		};
		$rows = new Replicator(static function (Container $row): void {
			$row->addText('cell');
		}, 1);
		$form->addComponent($rows, 'rows');
		$rows->createOne();
		$this->configurator->configure($form);
		dumpTrace($form);
		dumpTrace($rows);

		return $form;
	}

	public function given(Form $form): void
	{
		$input = $form->addText('given');
		$input->setDefaultValue(5);
		$input->setRequired();
		$form->removeComponent($form['given']);
		dumpTrace($form);
		dumpTrace($input);
	}

	private function addAddress(Form $form): void
	{
		$address = $form->addContainer('address');
		$address->addText('street');
	}

}
