<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\ComponentModel\Component;
use Nette\ComponentModel\IComponent;
use function PHPStan\dumpType;

/** The children of a UI component a class filter admits are of the filter's class (component-model 3). */
final class CmUiComponentChildrenFiltered extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

	protected function createComponentGrid(): CmUiComponentChildrenFilteredGrid
	{
		return new CmUiComponentChildrenFilteredGrid();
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
		$this->addComponent(new CmUiComponentChildrenFilteredOther(), 'other');
	}

	public function go(): void
	{
		foreach ($this->getComponents(false, CmUiComponentChildrenFilteredGrid::class) as $grid) {
			dumpType($grid); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\CmUiComponentChildrenFilteredGrid
		}
	}

}

final class CmUiComponentChildrenFilteredGrid extends Control
{

}

final class CmUiComponentChildrenFilteredOther extends Component
{

}
