<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

// A row factory registering itself again (a comment tree) and a nested replicator whose row factory creates rows of the
// outer one: the trace of a row reaches the same factory again while it is traced, which is cut there
// (TracedFormShapes::oneRow(), UnknownReason::CYCLE): the rows the trace reads before the cut keep their shape, the row
// at the cut is open. Without the guard the analysis of this file ran out of memory.
final class ReplicatorRowFactoryRecursion extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addDynamic('tree', [$this, 'buildRow']);
		$form->addDynamic('outer', [$this, 'buildOuter']);

		return $form;
	}

	public function buildRow(FormContainer $row): void
	{
		$row->addText('text');
		$row->addDynamic('replies', [$this, 'buildRow']);
	}

	public function buildOuter(FormContainer $row): void
	{
		$row->addText('title');
		$row->addDynamic('inner', [$this, 'buildInner']);
	}

	public function buildInner(FormContainer $row): void
	{
		$row->addText('name');
		$row->addDynamic('again', [$this, 'buildOuter']);
	}

	public function go(): void
	{
		dumpType($this['form']['tree'][0]['text']); // => Nette\Forms\Controls\TextInput
		dumpType($this['form']['tree'][0]['replies'][0]['text']); // => Nette\Forms\Controls\TextInput
		dumpType($this['form']['tree'][0]['replies'][0]['replies'][0]['text']); // => mixed
		dumpType($this['form']['outer'][0]['inner'][0]['name']); // => Nette\Forms\Controls\TextInput
		dumpType($this['form']['outer'][0]['inner'][0]['again'][0]['title']); // => Nette\Forms\Controls\TextInput
	}

}
