<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Packages\Datagrid;

use OriPhpstan\Nette\Latte\Packages\Datagrid\DatagridBinding;
use OriPhpstan\Nette\Latte\Packages\Datagrid\DatagridModel;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class DatagridBindingTest extends BaseTestCase
{

	public function testTheEdgesOfAColumnTypeTheRowByTheModelAndTheVariablesByTheCall(): void
	{
		$model = DatagridModel::forVersion('7.3.0');
		self::assertNotNull($model);
		$edges = DatagridBinding::edges(
			$model,
			[DatagridModel::SITE_COLUMN],
			'vendor/grid/templates',
			'\Grid',
			[['x', 'int', false], ['y', 'string', true], ['row', 'int', true]],
			'Column::setTemplate',
		);

		self::assertSame(
			[
				[
					'template' => 'vendor/grid/templates/datagrid.latte',
					'target' => '$column->getTemplate()',
					'provided' => [
						'vars' => ['row' => '\Contributte\Datagrid\Row|int', 'item' => 'mixed', 'x' => 'int'],
						'maybe' => ['y' => ['string', 'is handed to Column::setTemplate() on some paths only']],
						'open' => false,
						'opener' => "passes the variables of the grid's template, which the analysis does not model",
					],
				],
			],
			$edges,
		);
		self::assertSame($edges, DatagridBinding::decode(DatagridBinding::encode($edges)));
	}

	public function testVariablesNotKnownLeaveTheModelledOnesUntyped(): void
	{
		$model = DatagridModel::forVersion('7.3.0');
		self::assertNotNull($model);
		$edges = DatagridBinding::edges(
			$model,
			[DatagridModel::SITE_FILTER],
			't',
			'\Filter',
			null,
			'Filter::setTemplate',
		);

		self::assertCount(2, $edges);
		self::assertSame(
			[
				'vars' => ['filter' => 'mixed', 'input' => 'mixed', 'outer' => 'mixed'],
				'maybe' => [],
				'open' => false,
				'opener' => 'passes the variables handed to Filter::setTemplate(), which are not known',
			],
			$edges[0]['provided'],
		);
	}

	public function testAPayloadOfAnotherShapeGivesNoEdges(): void
	{
		self::assertSame([], DatagridBinding::decode('x'));
		self::assertSame([], DatagridBinding::decode('[{"template": 1}]'));
		self::assertSame([], DatagridBinding::decode('[1]'));
	}

}
