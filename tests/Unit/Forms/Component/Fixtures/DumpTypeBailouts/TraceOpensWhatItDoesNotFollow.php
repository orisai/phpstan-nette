<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

/** @orisai-nette-component-generic */ final class TraceOpensWhatItDoesNotFollowFormA extends Form
{

}

/** @orisai-nette-component-generic */ final class TraceOpensWhatItDoesNotFollowFormB extends Form
{

}

/** What the trace leaves open in a builder, and a handler shared by two forms. */
final class TraceOpensWhatItDoesNotFollow extends Control
{

	private Form $form;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('own');
	}

	/** A method of an anonymous class adding to the form is not followed: the form opens, the builder's property is not its. */
	protected function createComponentAnon(): Form
	{
		$form = new Form();
		$form->addText('a');
		$helper = new class ($form) {

			private Form $form;

			public function __construct(Form $form)
			{
				$this->form = $form;
			}

			public function add(): void
			{
				$this->form->addText('b');
			}

		};
		$helper->add();
		dumpType($form); // => Nette\Application\UI\Form{a: string, …+unknown(unfollowed_call)}
		dumpType($this->form); // => Nette\Application\UI\Form

		return $form;
	}

	/** A handler two factories register reads a field of one of them as possibly missing. */
	protected function createComponentFirst(): TraceOpensWhatItDoesNotFollowFormA
	{
		$form = new TraceOpensWhatItDoesNotFollowFormA();
		$form->addText('first');
		$form->onSuccess[] = [$this, 'done'];

		return $form;
	}

	protected function createComponentSecond(): TraceOpensWhatItDoesNotFollowFormB
	{
		$form = new TraceOpensWhatItDoesNotFollowFormB();
		$form->addText('second');
		$form->onSuccess[] = [$this, 'done'];

		return $form;
	}

	public function done(Form $form): void
	{
		dumpType($form); // => Nette\Application\UI\Form
		$form['first']->setRequired(); // !! Form component 'first' may not exist.
	}

	/** Items held in a local are read by their type. */
	protected function createComponentItems(): Form
	{
		$form = new Form();
		$items = ['a' => 'A', 'b' => 'B'];
		$form->addSelect('local')->setItems($items);
		$form->addSelect('literal')->setItems(['a' => 'A', 'b' => 'B']);
		$form->addSelect('arg', null, $items);
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{local: 'a'|'b'|null, literal: 'a'|'b'|null, arg: 'a'|'b'|null}

		return $form;
	}

}
