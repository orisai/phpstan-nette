<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\ComponentModel\Container;
use Nette\ComponentModel\IComponent;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

final class OnlyNarrowFormFactory
{

	public function createForApp(): ApplicationForm
	{
		return new ApplicationForm();
	}

}

class OnlyNarrowWidget extends Control
{

	private OnlyNarrowFormFactory $formFactory;

	public function __construct(OnlyNarrowFormFactory $formFactory)
	{
		$this->formFactory = $formFactory;
	}

	protected function createComponentForm(): ApplicationForm
	{
		$form = $this->formFactory->createForApp();
		$form->addSelect('kind');

		return $form;
	}

}

interface OnlyNarrowWidgetFactory
{

	public function create(): OnlyNarrowWidget;

}

final class TreeTypesOnlyNarrow extends Presenter
{

	private OnlyNarrowWidgetFactory $widgetFactory;

	private Control $held;

	public function __construct(OnlyNarrowWidgetFactory $widgetFactory, Control $held)
	{
		parent::__construct();
		$this->widgetFactory = $widgetFactory;
		$this->held = $held;
	}

	protected function createComponentWidget(): Control
	{
		return $this->widgetFactory->create();
	}

	/**
	 * @param list<mixed> $args
	 */
	public function read(Presenter $presenter, Container $container, string $name, array $args): void
	{
		dumpType($this['noFactory']); // => mixed~null
		dumpType($presenter['crumbs']); // => mixed~null
		dumpType($this->held['form']); // => mixed~null
		dumpType($this->getComponent($name)); // => Nette\ComponentModel\IComponent
		dumpType($container->getComponent(...$args)); // => Nette\ComponentModel\IComponent
		dumpType($this['widget']['form']['kind']); // => Nette\Forms\Controls\SelectBox
	}

	public function readsIComponent(Container $container, string $name): IComponent
	{
		return $container->getComponent($name);
	}

}
