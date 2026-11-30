<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

// nette/forms' Container::__clone() throws NotImplementedException on every supported line, so a clone of a form, of a
// container of one or of a replicator never completes and nothing after it runs. The composer runs no clone as a call
// and cannot end the path there: the copy is an object of its own the tree does not follow (open), the original keeps
// what is added to it. A control's clone completes, detached from its form.
final class MCloneOfAFormNeverCompletes extends Control
{

	private ApplicationForm $prototype;

	public function __construct()
	{
		$this->prototype = new ApplicationForm();
		$this->prototype->addText('shared');
	}

	public function addToTheCopy(): void
	{
		$form = new ApplicationForm();
		$form->addText('kept');
		$copy = clone $form;
		$copy->addText('copy');
		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{kept: string}
		dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{…+unknown(unresolved_origin)}
	}

	public function addToTheOriginal(): void
	{
		$form = new ApplicationForm();
		$form->addText('kept');
		$copy = clone $form;
		$form->addText('after');
		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{kept: string, after: string}
		dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{…+unknown(unresolved_origin)}
	}

	public function inALoop(): void
	{
		$form = new ApplicationForm();
		$form->addText('kept');
		foreach (['a', 'b'] as $name) {
			$copy = clone $form;
			$copy->addText($name);
			dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{…+unknown(unresolved_origin)}
		}

		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{kept: string}
	}

	public function handleReadBefore(): void
	{
		$form = new ApplicationForm();
		$a = $form->addText('a');
		$copy = clone $form;
		$a->setRequired();
		dumpType($a); // => Nette\Forms\Controls\TextInput
		dumpType($form['a']); // => Nette\Forms\Controls\TextInput
		dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{…+unknown(unresolved_origin)}
	}

	public function containerCopy(): void
	{
		$form = new ApplicationForm();
		$c = $form->addContainer('c');
		$c->addText('x');
		$copy = clone $form['c'];
		dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{…+unknown(unresolved_origin)}
		dumpType($copy->getForm(false)); // => Nette\Forms\Form|null
		dumpType($form['c']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
	}

	public function controlCopy(): void
	{
		$form = new ApplicationForm();
		$form->addText('a');
		$copy = clone $form['a'];
		dumpType($copy); // => Nette\Forms\Controls\TextInput
		dumpType($copy->getForm(false)); // => Nette\Forms\Form|null
	}

	public function replicatorCopy(): void
	{
		$form = new ApplicationForm();
		$form->addDynamic('rows', static function (FormContainer $c): void {
			$c->addText('x');
		});
		$copy = clone $form;
		$rows = clone $form['rows'];
		dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{…+unknown(unresolved_origin)}
		dumpType($rows); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
		dumpType($form['rows']); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}>
	}

	protected function createComponentCopied(): ApplicationForm
	{
		$form = clone $this->prototype;
		$form->addText('x');
		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm{…+unknown(unresolved_origin)}

		return $form;
	}

	public function readTheCopied(): void
	{
		dumpType($this['copied']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm
	}

}
