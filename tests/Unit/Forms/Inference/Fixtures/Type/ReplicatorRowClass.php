<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Kdyby\Replicator\Container as Replicator;
use Nette\Forms\Container;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassConstructorReplicator;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassCreatingReplicator;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassDefaultOnlyReplicator;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassNarrowedReplicator;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassRow;
use function PHPStan\Testing\assertType;

final class ReplicatorRowClass
{

	public function nothingStated(): void
	{
		$form = new Form();
		$form['rows'] = new Replicator(static function ($row): void {
			$row->addText('a');
		});

		assertType('Nette\Forms\Container{a: string}', $form['rows'][0]);
	}

	public function factoryParameter(): void
	{
		$form = new Form();
		$form['rows'] = new Replicator(static function (RowClassRow $row): void {
			$row->addText('a');
		});

		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassRow{a: string}', $form['rows'][0]);
	}

	public function propertyWritten(): void
	{
		$form = new Form();
		$replicator = new Replicator(static function ($row): void {
			$row->addText('a');
		});
		$replicator->containerClass = RowClassRow::class;
		$form['rows'] = $replicator;

		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassRow{a: string}', $form['rows'][0]);
	}

	public function propertyWrittenOnSomePaths(bool $flag): void
	{
		$form = new Form();
		$replicator = new Replicator(static function ($row): void {
			$row->addText('a');
		});
		if ($flag) {
			$replicator->containerClass = RowClassRow::class;
		}

		$form['rows'] = $replicator;

		assertType('Nette\Forms\Container{a: string}', $form['rows'][0]);
	}

	/**
	 * @param class-string<Container> $class
	 */
	public function propertyWrittenUnknown(string $class): void
	{
		$form = new Form();
		$replicator = new Replicator(static function ($row): void {
			$row->addText('a');
		});
		$replicator->containerClass = RowClassRow::class;
		$replicator->containerClass = $class;
		$form['rows'] = $replicator;

		assertType('Nette\Forms\Container{a: string}', $form['rows'][0]);
	}

	public function propertyNarrowed(): void
	{
		$form = new Form();
		$form['rows'] = new RowClassNarrowedReplicator(static function ($row): void {
			$row->addText('a');
		});

		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassRow{a: string}', $form['rows'][0]);
	}

	/**
	 * @param class-string<RowClassRow> $class
	 */
	public function propertyNarrowedWrittenUnknown(string $class): void
	{
		$form = new Form();
		$replicator = new RowClassNarrowedReplicator(static function ($row): void {
			$row->addText('a');
		});
		$replicator->containerClass = $class;
		$form['rows'] = $replicator;

		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassRow{a: string}', $form['rows'][0]);
	}

	public function propertyDefaultOnly(): void
	{
		$form = new Form();
		$form['rows'] = new RowClassDefaultOnlyReplicator(static function ($row): void {
			$row->addText('a');
		});

		assertType('Nette\Forms\Container{a: string}', $form['rows'][0]);
	}

	public function createContainerDeclared(): void
	{
		$form = new Form();
		$form['rows'] = new RowClassCreatingReplicator(static function ($row): void {
			$row->addText('a');
		});

		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassRow{a: string}', $form['rows'][0]);
		assertType('array<int|string, Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassRow{a: string}>', $form['rows']);
	}

	public function constructorCallableType(): void
	{
		$form = new Form();
		$form['rows'] = new RowClassConstructorReplicator(static function ($row): void {
			$row->addText('a');
		});

		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassRow{a: string}', $form['rows'][0]);
	}

	public function addMethodCallableType(): void
	{
		$form = new RowClassForm();
		$form->addDynamic('rows', static function ($row): void {
			$row->addText('a');
		});

		assertType('Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type\RowClass\RowClassRow{a: string}', $form['rows'][0]);
	}

}
