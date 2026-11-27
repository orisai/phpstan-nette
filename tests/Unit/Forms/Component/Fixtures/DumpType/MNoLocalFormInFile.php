<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support\MNoLocalFormFactory;
use function PHPStan\dumpType;

// No local of this file is assigned a `new` form: every form comes from the factory service a private property of the
// abstract base holds, and each read of it is typed. The base's builder runs no implementation of its abstract hook, so
// the values after the hook may hold what a subclass adds; a subclass's form holds what its hook adds.
abstract class MNoLocalFormInFileBase extends Control
{

	private MNoLocalFormFactory $formFactory;

	private ?Form $held = null;

	public function __construct(MNoLocalFormFactory $formFactory)
	{
		$this->formFactory = $formFactory;
	}

	abstract protected function configure(Form $form): void;

	protected function createComponentForm(): Form
	{
		$form = $this->formFactory->createForm();
		$form->addText('name')->setRequired();
		dumpType($form['name']); // => Nette\Forms\Controls\TextInput
		$this->configure($form);
		dumpType($form->getValues('array')); // => array{note: string, name: string, ...<string, mixed>}
		$form->onSuccess[] = function (Form $form, array $values): void {
			dumpType($values['name']); // => non-empty-string
		};

		return $form;
	}

	public function readMissing(): void
	{
		$form = $this->formFactory->createForm();
		dumpType($form['missing']); // => *ERROR*
	}

	public function hold(): void
	{
		$this->held = $this->formFactory->createForm();
		$this->held->addText('kept');
	}

	public function readHeld(): void
	{
		if ($this->held !== null) {
			dumpType($this->held['kept']); // => Nette\Forms\Controls\TextInput
		}
	}

}

final class MNoLocalFormInFileControl extends MNoLocalFormInFileBase
{

	protected function configure(Form $form): void
	{
		$form->addCheckbox('agree');
		dumpType($form['name']); // => Nette\Forms\Controls\TextInput
	}

	public function render(): void
	{
		dumpType($this['form']['agree']); // => Nette\Forms\Controls\Checkbox
		dumpType($this['form']->getValues('array')); // => array{note: string, name: string, agree: bool}
	}

}
