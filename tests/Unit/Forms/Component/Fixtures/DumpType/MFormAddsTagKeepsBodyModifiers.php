<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

final class MFormAddsTagKeepsBodyModifiersForm extends Form
{

	/**
	 * @orisai-nette-form-adds $name
	 */
	public function addNullableText(string $name, string $label): TextInput
	{
		return $this->addText($name, $label)->setNullable();
	}

	/**
	 * @orisai-nette-form-adds $name Nette\Forms\Controls\TextArea
	 */
	public function addNote(string $name): void
	{
		$this->addText($name)->setNullable()->setRequired(false);
	}

	/**
	 * @orisai-nette-form-adds $first Nette\Forms\Controls\TextInput
	 * @orisai-nette-form-adds $second Nette\Forms\Controls\SelectBox
	 */
	public function addPair(string $first, string $second): void
	{
		$this->addText($first)->setNullable();
		$this->addText($second);
	}

}

final class MFormAddsTagKeepsBodyModifiersFactory
{

	public function createForm(): MFormAddsTagKeepsBodyModifiersForm
	{
		$form = new MFormAddsTagKeepsBodyModifiersForm();
		$form->addProtection('expired');

		return $form;
	}

}

abstract class MFormAddsTagKeepsBodyModifiersBase extends Control
{

	private MFormAddsTagKeepsBodyModifiersFactory $formFactory;

	public function __construct(MFormAddsTagKeepsBodyModifiersFactory $formFactory)
	{
		$this->formFactory = $formFactory;
	}

	abstract protected function buildFields(MFormAddsTagKeepsBodyModifiersForm $form): void;

	protected function createComponentForm(): MFormAddsTagKeepsBodyModifiersForm
	{
		$form = $this->formFactory->createForm();
		$form->addNullableText('nick', 'Nick');
		$this->buildFields($form);

		return $form;
	}

}

final class MFormAddsTagKeepsBodyModifiersControl extends MFormAddsTagKeepsBodyModifiersBase
{

	protected function buildFields(MFormAddsTagKeepsBodyModifiersForm $form): void
	{
		$form->addNote('note');
		$form->addPair('one', 'two');
	}

	public function render(): void
	{
		dumpType($this['form']->getValues('array')); // => array{nick: non-empty-string|null, note: non-empty-string|null, one: non-empty-string|null, two: int|string|null}
		dumpType($this['form']['note']); // => Nette\Forms\Controls\TextArea
		dumpType($this['form']['two']); // => Nette\Forms\Controls\SelectBox
	}

}

final class MFormAddsTagKeepsBodyModifiersPresenter extends Presenter
{

	private MFormAddsTagKeepsBodyModifiersFactory $formFactory;

	public function __construct(MFormAddsTagKeepsBodyModifiersFactory $formFactory)
	{
		parent::__construct();
		$this->formFactory = $formFactory;
	}

	public function actionDefault(): void
	{
		dumpType($this['control']['form']['nick']->getValue()); // => non-empty-string|null
	}

	protected function createComponentControl(): MFormAddsTagKeepsBodyModifiersControl
	{
		return new MFormAddsTagKeepsBodyModifiersControl($this->formFactory);
	}

}
