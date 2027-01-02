<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\DirectFactory;

final class DirectFactoryCallables
{

	public function run(DirectFactoryControl $control, ?DirectFactoryControl $maybe): void
	{
		$maybe?->createComponentDatagrid();
		$control->addComponent(name: 'panel', component: $control->createComponentDatagrid());
		$first = $control->createComponentDatagrid(...);
		$first();
		$second = $control->createComponentDatagrid(...)();
		$control->addComponent($control->createComponentDatagrid(...)(), 'datagrid');
	}

}
