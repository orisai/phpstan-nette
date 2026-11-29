<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\ReplicatorRows\Kdyby3;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

// A local holding a replicator carries the rows its parent builds: every read through `$form['rep']` reads the same
// through the local and through a closure capturing it.
final class ReplicatorLocalRows extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$rows = $form->addDynamic('rep', function (FormContainer $c): void {
			$c->addSelect('question', null, []);
		});
		dumpType($rows); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{question: int|string|null}>
		dumpType($rows->getContainers()); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{question: int|string|null}>
		dumpType($rows[0]); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{question: int|string|null}
		dumpType($rows[0]['question']); // => Nette\Forms\Controls\SelectBox
		dumpType($rows->createOne()); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{question: int|string|null}
		$form->onAnchor[] = function () use ($rows, $form): void {
			dumpType($rows); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{question: int|string|null}>
			dumpType($rows->getContainers()); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{question: int|string|null}>
			dumpType($form['rep']->getContainers()); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{question: int|string|null}>
			foreach ($rows->getContainers() as $i => $row) {
				dumpType($row['question']); // => Nette\Forms\Controls\SelectBox
				dumpType($rows[$i]['question']); // => Nette\Forms\Controls\SelectBox
			}
			dumpType($rows['add']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSubmitButton
		};
		$rows->addSubmit('add');
		dumpType($form['rep']); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{question: int|string|null}>

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['rep']->getContainers()); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{question: int|string|null}>
	}

}
