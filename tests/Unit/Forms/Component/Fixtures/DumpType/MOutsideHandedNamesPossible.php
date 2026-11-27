<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

final class MOutsideHandedNamesPossibleFactory
{

	public function createForm(): Form
	{
		$form = new Form();
		$form->addHidden('token')->setOmitted();

		return $form;
	}

}

abstract class MOutsideHandedNamesPossibleBase extends Control
{

	private MOutsideHandedNamesPossibleFactory $formFactory;

	public function __construct(MOutsideHandedNamesPossibleFactory $formFactory)
	{
		$this->formFactory = $formFactory;
	}

	abstract protected function buildFields(Form $form): void;

	protected function createComponentForm(): Form
	{
		$form = $this->formFactory->createForm();
		$form->addText('title');
		$this->buildFields($form);

		return $form;
	}

}

final class MOutsideHandedNamesPossibleControl extends MOutsideHandedNamesPossibleBase
{

	protected function buildFields(Form $form): void
	{
		$form->addText('note');
	}

	public function handleFill(): void
	{
		$this->fill($this['form']);
	}

	public function handleWrite(): void
	{
		$this['form']['written'] = new TextInput();
	}

	public function render(): void
	{
		dumpType($this['form']->getValues('array')); // => array{title: string, note: string, ...<string, mixed>}
		$this['form']['filled']->getValue();
		$this['form']['written']->getValue();
	}

	private function fill(Form $form): void
	{
		$form->addText('filled');
	}

}

final class MOutsideHandedNamesPossiblePresenter extends Presenter
{

	private MOutsideHandedNamesPossibleFactory $formFactory;

	public function __construct(MOutsideHandedNamesPossibleFactory $formFactory)
	{
		parent::__construct();
		$this->formFactory = $formFactory;
	}

	public function actionDefault(): void
	{
		dumpType($this['control']['form']->getValues('array')); // => array{title: string, note: string, ...<string, mixed>}
		$this['control']['form']['filled']->getValue();
		$this['control']['form']['nope']->getValue();
	}

	protected function createComponentControl(): MOutsideHandedNamesPossibleControl
	{
		return new MOutsideHandedNamesPossibleControl($this->formFactory);
	}

}
