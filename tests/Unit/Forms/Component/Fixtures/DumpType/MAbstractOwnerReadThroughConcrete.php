<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use function PHPStan\dumpType;

/** @orisai-nette-component-scope parent read */ abstract class MAbstractOwnerReadThroughConcrete extends Control
{

	private string $label;

	public function __construct(string $label)
	{
		$this->label = $label;
	}

	abstract protected function createComponentForm(): Form;

	public function render(): void
	{
		dumpType($this->label); // => string
		dumpType($this['form']->getValues('array')); // => array<string, mixed>
	}

}

final class MAbstractOwnerReadThroughConcreteProject extends MAbstractOwnerReadThroughConcrete
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addSelect('widget_type', 'Type', []);
		$form->addSelect('widget_view_type_id', 'View', []);

		return $form;
	}

}

final class MAbstractOwnerReadThroughConcreteSlide extends MAbstractOwnerReadThroughConcrete
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addSelect('widget_type', 'Type', []);
		$form->addText('slide');

		return $form;
	}

}

/** @orisai-nette-component-scope parent read */ final class MAbstractOwnerReadThroughConcretePlain extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addSelect('widget_view_type_id', 'View', []);

		return $form;
	}

	public function handleLoad(): void
	{
		$this['form']['widget_view_type_id']->setItems([]);
		$this['form']->addText('loaded');
	}

}

interface MAbstractOwnerReadThroughConcreteFactory
{

	public function create(string $label): MAbstractOwnerReadThroughConcreteProject;

}

final class MAbstractOwnerReadThroughConcretePresenter extends Presenter
{

	private MAbstractOwnerReadThroughConcreteFactory $factory;

	public function __construct(MAbstractOwnerReadThroughConcreteFactory $factory)
	{
		parent::__construct();
		$this->factory = $factory;
	}

	public function actionAdd(): void
	{
		dumpType($this['viaFactory']['form']->getValues('array')); // => array{widget_type: int|string|null, widget_view_type_id: int|string|null}
		dumpType($this['viaNew']['form']->getValues('array')); // => array{widget_type: int|string|null, widget_view_type_id: int|string|null}
		$this['viaNew']['form']['slide']->getValue(); // !! Form component 'slide' does not exist.
		dumpType($this['plain']['form']->getValues('array')); // => array{widget_view_type_id: int|string|null, loaded?: string}
	}

	protected function createComponentViaFactory(): MAbstractOwnerReadThroughConcrete
	{
		return $this->factory->create('factory');
	}

	protected function createComponentViaNew(): MAbstractOwnerReadThroughConcrete
	{
		return new MAbstractOwnerReadThroughConcreteProject('new');
	}

	protected function createComponentPlain(): MAbstractOwnerReadThroughConcretePlain
	{
		return new MAbstractOwnerReadThroughConcretePlain();
	}

}
