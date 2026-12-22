<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\ComponentModel\Component;
use Nette\ComponentModel\IComponent;
use function PHPStan\dumpType;

/** A UI component's children are more than its factories' components: getComponents() stays declared. */
final class UiComponentChildrenStayOpen extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

	protected function createComponentGrid(): UiComponentChildrenStayOpenGrid
	{
		return new UiComponentChildrenStayOpenGrid();
	}

	/** @var callable(): IComponent */
	private $factory;

	public function __construct(callable $factory)
	{
		$this->factory = $factory;
	}

	protected function createComponentOpaque(): IComponent
	{
		return ($this->factory)();
	}

	public function attachMore(): void
	{
		$this->addComponent(new UiComponentChildrenStayOpenOther(), 'other');
	}

	public function go(): void
	{
		foreach ($this->getComponents() as $component) {
			dumpType($component); // => Nette\ComponentModel\IComponent
		}

		foreach ($this['form']->getComponents() as $control) {
			dumpType($control); // => Nette\Forms\Controls\TextInput
		}
	}

}

final class UiComponentChildrenStayOpenGrid extends Control
{

}

final class UiComponentChildrenStayOpenOther extends Component
{

}
