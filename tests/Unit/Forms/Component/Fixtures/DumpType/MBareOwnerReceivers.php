<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use function PHPStan\dumpType;

final class MBareOwnerReceiversFormFactory
{

	public function createForm(): Form
	{
		$form = new Form();
		$form->addHidden('token')->setOmitted();

		return $form;
	}

}

/** @orisai-nette-component-scope anyone read */ abstract class MBareOwnerReceiversBase extends Control
{

	private MBareOwnerReceiversFormFactory $formFactory;

	public function __construct(MBareOwnerReceiversFormFactory $formFactory)
	{
		$this->formFactory = $formFactory;
	}

	abstract protected function buildFields(Form $form): void;

	protected function createComponentForm(): Form
	{
		$form = $this->formFactory->createForm();
		$form->addText('title')->setRequired();
		$this->buildFields($form);

		return $form;
	}

}

final class MBareOwnerReceiversContract extends MBareOwnerReceiversBase
{

	protected function buildFields(Form $form): void
	{
		$form->addInteger('ico');
	}

}

final class MBareOwnerReceiversAgreement extends MBareOwnerReceiversBase
{

	protected function buildFields(Form $form): void
	{
		$form->addText('note');
	}

	public function peek(MBareOwnerReceiversContract $other): void
	{
		dumpType($other['form']['ico']); // => Nette\Forms\Controls\TextInput
		$other['form']['note']->getValue(); // !! Form component 'note' does not exist.
		dumpType($this['form']['note']); // => Nette\Forms\Controls\TextInput
	}

}

interface MBareOwnerReceiversContractFactory
{

	public function create(): MBareOwnerReceiversContract;

}

final class MBareOwnerReceiversReader
{

	private MBareOwnerReceiversContract $held;

	public function __construct(MBareOwnerReceiversContract $held)
	{
		$this->held = $held;
	}

	public function property(): void
	{
		dumpType($this->held['form']->getValues('array')); // => array{title: string, ico: int|string|null}
		$this->held['form']['note']->getValue(); // !! Form component 'note' does not exist.
	}

	public function contract(MBareOwnerReceiversContract $owner): void
	{
		dumpType($owner['form']->getValues('array')); // => array{title: string, ico: int|string|null}
		dumpType($owner['form']['ico']); // => Nette\Forms\Controls\TextInput
		$owner['form']['note']->getValue(); // !! Form component 'note' does not exist.
	}

	public function base(MBareOwnerReceiversBase $owner): void
	{
		dumpType($owner['form']->getValues('array')); // => array{title: string, ...<string, mixed>}
		$owner['form']['nope']->getName(); // !! Form component 'nope' may not exist.
	}

	public function returned(MBareOwnerReceiversPresenter $presenter): void
	{
		dumpType($presenter->contract()['form']['ico']); // => Nette\Forms\Controls\TextInput
		$presenter->contract()['form']['note']->getValue(); // !! Form component 'note' does not exist.
	}

}

final class MBareOwnerReceiversPresenter extends Presenter
{

	private MBareOwnerReceiversContractFactory $factory;

	public function __construct(MBareOwnerReceiversContractFactory $factory)
	{
		parent::__construct();
		$this->factory = $factory;
	}

	public function contract(): MBareOwnerReceiversContract
	{
		return $this->factory->create();
	}

	public function actionDefault(): void
	{
		dumpType($this['contract']['form']->getValues('array')); // => array{title: string, ico: int|string|null}
		dumpType($this['contract']['form']['ico']); // => Nette\Forms\Controls\TextInput
		$this['contract']['form']['note']->getValue(); // !! Form component 'note' does not exist.
	}

	protected function createComponentContract(): MBareOwnerReceiversBase
	{
		return $this->factory->create();
	}

}
