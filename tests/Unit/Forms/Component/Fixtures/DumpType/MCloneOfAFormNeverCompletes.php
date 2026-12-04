<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

// nette/forms' Container::__clone() throws NotImplementedException on every supported line, so a clone of a form, of a
// container of one or of a replicator never completes and nothing after it runs. A clone of a local, a property of
// `$this` or a child of either read by literal names holding a form the trace created ends the path there
// (FormsTraceHooks::throwsAt()): what follows it has no traced answer, PHPStan's type stands (the copy of a child is
// typed as its source, by PHPStan's clone). A property the path does not hold a creation of (`clone $this->prototype`
// in a factory the constructor's form does not reach) is not stated as terminating: its copy is an object of its own the
// tree does not follow (open). A control's clone completes, detached from its form.
final class MCloneOfAFormNeverCompletes extends Control
{

	private AppForm $prototype;

	public function __construct()
	{
		$this->prototype = new AppForm();
		$this->prototype->addText('shared');
	}

	public function addToTheCopy(): void
	{
		$form = new AppForm();
		$form->addText('kept');
		$copy = clone $form;
		$copy->addText('copy');
		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
		dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
	}

	public function addToTheOriginal(): void
	{
		$form = new AppForm();
		$form->addText('kept');
		$copy = clone $form;
		$form->addText('after');
		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
		dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
	}

	public function inALoop(): void
	{
		$form = new AppForm();
		$form->addText('kept');
		foreach (['a', 'b'] as $name) {
			$copy = clone $form;
			$copy->addText($name);
			dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
		}

		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
	}

	public function handleReadBefore(): void
	{
		$form = new AppForm();
		$a = $form->addText('a');
		$copy = clone $form;
		$a->setRequired();
		dumpType($a); // => Nette\Forms\Controls\TextInput
		dumpType($form['a']); // => Nette\Forms\Controls\TextInput
		dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
	}

	public function containerCopy(): void
	{
		$form = new AppForm();
		$c = $form->addContainer('c');
		$c->addText('x');
		$copy = clone $form['c'];
		dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}
		dumpType($copy->getForm(false)); // => Nette\Forms\Form|null
		dumpType($form['c']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer
	}

	public function propertyCopy(): void
	{
		$this->prototype = new AppForm();
		$this->prototype->addText('p');
		$form = $this->prototype;
		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{p: string, …+unknown(unfollowed_call)}
		$copy = clone $this->prototype;
		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
	}

	public function controlCopy(): void
	{
		$form = new AppForm();
		$form->addText('a');
		$copy = clone $form['a'];
		dumpType($copy); // => Nette\Forms\Controls\TextInput
		dumpType($copy->getForm(false)); // => Nette\Forms\Form|null
	}

	public function replicatorCopy(): void
	{
		$form = new AppForm();
		$form->addDynamic('rows', static function (FormContainer $c): void {
			$c->addText('x');
		});
		$copy = clone $form;
		$rows = clone $form['rows'];
		dumpType($copy); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
		dumpType($rows); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer
		dumpType($form['rows']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer
	}

	protected function createComponentCopied(): AppForm
	{
		$form = clone $this->prototype;
		$form->addText('x');
		dumpType($form); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{…+unknown(unresolved_origin)}

		return $form;
	}

	public function readTheCopied(): void
	{
		dumpType($this['copied']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm
	}

}
