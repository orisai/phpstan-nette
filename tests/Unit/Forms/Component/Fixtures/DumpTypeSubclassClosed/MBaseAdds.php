<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeSubclassClosed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use function PHPStan\dumpType;

/** @orisai-nette-component-generic */
abstract class MBaseAddsControl extends Control
{

	abstract protected function createComponentAbstractForm(): Form;

	protected function createComponentBuiltForm(): Form
	{
		$form = new Form();
		$form->addText('base');

		return $form;
	}

}

/** @orisai-nette-component-generic */
final class MBaseAddsFirst extends MBaseAddsControl
{

	protected function createComponentAbstractForm(): Form
	{
		$form = new Form();
		$form->addText('first');

		return $form;
	}

	public function values(): void
	{
		dumpType($this['abstractForm']->getValues('array')); // => array{first: string, added?: string}
		dumpType($this['builtForm']->getValues('array')); // => array{base: string, added?: string}
	}

}

/** @orisai-nette-component-generic */
final class MBaseAddsSecond extends MBaseAddsControl
{

	protected function createComponentAbstractForm(): Form
	{
		$form = new Form();
		$form->addText('second');

		return $form;
	}

	protected function createComponentBuiltForm(): Form
	{
		$form = new Form();
		$form->addText('own');

		return $form;
	}

	public function values(): void
	{
		dumpType($this['abstractForm']->getValues('array')); // => array{second: string, added?: string, onlySecond?: string}
		dumpType($this['builtForm']->getValues('array')); // => array{own: string, added?: string}
	}

}

interface MBaseAddsFactory
{

	public function create(): MBaseAddsControl;

}

final class MBaseAddsPresenter extends Presenter
{

	private MBaseAddsFactory $factory;

	public function __construct(MBaseAddsFactory $factory)
	{
		parent::__construct();
		$this->factory = $factory;
	}

	public function actionAdding(): void
	{
		$this['any']['abstractForm']->addText('added');
		$this['any']['builtForm']->addText('added');
	}

	public function actionRemoving(): void
	{
		$this['any']['abstractForm']->removeComponent($this['any']['abstractForm']['first']);
		$this['any']['builtForm']->removeComponent($this['any']['builtForm']['base']);
	}

	public function actionAddingToTheCreated(): void
	{
		$this['second']['abstractForm']->addText('onlySecond');
	}

	protected function createComponentAny(): MBaseAddsControl
	{
		return $this->factory->create();
	}

	protected function createComponentSecond(): MBaseAddsControl
	{
		return new MBaseAddsSecond();
	}

}

/** @orisai-nette-component-generic */
class MBaseAddsConcrete extends Control
{

	protected function createComponentConcreteForm(): Form
	{
		$form = new Form();
		$form->addText('base');

		return $form;
	}

}

/** @orisai-nette-component-generic */
final class MBaseAddsConcreteSubclass extends MBaseAddsConcrete
{

	public function values(): void
	{
		dumpType($this['concreteForm']->getValues('array')); // => array{base: string, handed?: string}
	}

}

interface MBaseAddsConcreteFactories
{

	public function named(string $name): MBaseAddsConcrete;

	public function other(): MBaseAddsConcrete;

}

final class MBaseAddsConcretePresenter extends Presenter
{

	private MBaseAddsConcreteFactories $factories;

	public function __construct(MBaseAddsConcreteFactories $factories)
	{
		parent::__construct();
		$this->factories = $factories;
	}

	public function actionAdding(): void
	{
		$this['created']['concreteForm']->addText('created');
		$this['given']['concreteForm']->addText('handed');
	}

	protected function createComponentCreated(): MBaseAddsConcrete
	{
		return new MBaseAddsConcrete();
	}

	protected function createComponentGiven(): MBaseAddsConcrete
	{
		return $this->factories->named('given');
	}

}
