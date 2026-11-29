<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use function PHPStan\dumpType;

final class HandlerSenderNonFinalLeaf extends Control
{

}

class HandlerSenderNonFinalGrid extends Control
{

	protected function createComponentFilter(): Control
	{
		return new HandlerSenderNonFinalLeaf();
	}

}

// A public handler of a class that is not final receives the object it was registered on as a private one does: public
// visibility is incidental (a subclass appending it elsewhere is not read).
class HandlerSenderNonFinal extends Control
{

	protected function createComponentGrid(): Control
	{
		$grid = new HandlerSenderNonFinalGrid();
		$grid->onAnchor[] = [$this, 'gridAnchored'];

		return $grid;
	}

	public function gridAnchored(Control $grid): void
	{
		dumpType($grid['filter']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\HandlerSenderNonFinalLeaf
	}

	public function calledDirectly(Control $grid): void
	{
		dumpType($grid['filter']); // => mixed~null
	}

	public function call(): void
	{
		$this->calledDirectly($this['grid']);
	}

}

class HandlerSenderNonFinalPresenter extends Presenter
{

	protected function createComponentSearchForm(): Form
	{
		$form = new Form();
		$form->addText('q');
		$form->onSuccess[] = [$this, 'searchSucceeded'];

		return $form;
	}

	public function searchSucceeded(Form $form, array $values): void
	{
		dumpType($form['q']); // => Nette\Forms\Controls\TextInput
		dumpType($values['q']); // => mixed
		dumpType($values); // => array
	}

}
