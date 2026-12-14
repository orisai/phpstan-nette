<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Vendor\TracedVendorGrid;
use function assert;

/** A control registering many columns, each with a closure, on a vendor data grid that builds its inner form itself. */
final class TracedGridControl extends Control
{

	/** @var array<int|string, mixed> */
	private array $edited = [];

	/** @var array<string, string> */
	private array $states = [];

	protected function createComponentGrid(): TracedVendorGrid
	{
		$grid = new TracedVendorGrid();
		$grid->addColumn('serial', 'Serial')
			->setCustomRender(static fn ($row): string => (string) $row->serial)
			->setEditableCallback(function ($id, $value): void {
				$this->edited[$id] = $value;
			});
		$grid->addColumn('type', 'Type')
			->setCustomRender(static fn ($row): string => (string) $row->type)
			->setFilterSelect(['' => '', 'a' => 'A'] + $this->states);
		$grid->addColumn('state', 'State')
			->setCustomRender(static fn ($row): string => (string) $row->state);
		$grid->addColumn('parcel', 'Parcel')
			->setCustomRender(static fn ($row): string => (string) $row->parcel)
			->setEditableCallback(function ($id, $value): void {
				$this->edited[$id] = $value;
			});
		$grid->addColumn('changed', 'Changed')
			->setCustomRender(static fn ($row): string => (string) $row->changed);
		$grid->addColumn('first', 'First')
			->setCustomRender(static fn ($row): string => (string) $row->first)
			->setFilterSelect(['' => '', 'a' => 'A'] + $this->states);
		$grid->addColumn('last', 'Last')
			->setCustomRender(static fn ($row): string => (string) $row->last)
			->setEditableCallback(function ($id, $value): void {
				$this->edited[$id] = $value;
			});
		$grid->addColumn('login', 'Login')
			->setCustomRender(static fn ($row): string => (string) $row->login);
		$grid->addColumn('user', 'User')
			->setCustomRender(static fn ($row): string => (string) $row->user);
		$grid->addColumn('project', 'Project')
			->setCustomRender(static fn ($row): string => (string) $row->project)
			->setEditableCallback(function ($id, $value): void {
				$this->edited[$id] = $value;
			})
			->setFilterSelect(['' => '', 'a' => 'A'] + $this->states);
		$grid->addColumn('note', 'Note')
			->setCustomRender(static fn ($row): string => (string) $row->note);
		$grid->addColumn('created', 'Created')
			->setCustomRender(static fn ($row): string => (string) $row->created);
		$grid->render();

		return $grid;
	}

	public function renderExport(): void
	{
		$grid = $this['grid'];
		assert($grid instanceof TracedVendorGrid);
		$form = $grid->getForm();
		$form->getValues();
	}

}
