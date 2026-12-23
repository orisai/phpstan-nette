<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsAddedAhead;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsCheckedByAnOverride;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsCreatedWhenRead;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsRefusedWhenRead;
use function rand;

final class CreatedRowExistenceCheck extends Control
{

	public function decided(): void
	{
		$isset = isset($this['form']['rows'][0]);
		$empty = empty($this['form']['rows']['0']);
		$coalesce = $this['form']['rows'][1] ?? null;
		$rows = $this['form']['rows'];
		$exists = $rows->offsetExists('first');
		$below = isset($rows[0]['name']);
		$belowEmpty = empty($rows[0]['name']);
		$belowCoalesce = $rows[0]['name'] ?? null;
		$never = isset($rows[0]['nope']);
		unset($rows[2]);
		$removedRow = isset($rows[2]);
		if (isset($rows[3])) {
			$rows[3]['name']->setRequired();
		}
	}

	public function ofAnOwnClass(): void
	{
		$form = new AppForm();
		$form['rows'] = new RowsCreatedWhenRead(static function (Container $row): void {
			$row->addText('name');
		});
		$row = isset($form['rows'][0]);
		$below = isset($form['rows'][1]['name']);
		$again = isset($form['rows'][0]);
	}

	public function silent(int $id, string $name): void
	{
		$rows = $this['form']['rows'];
		$computed = isset($rows[$id], $rows[$name]);
		$computedBelow = isset($rows[$id]['name']);
		$belowOnSomePaths = isset($rows[0]['sometimes']);
		$invalid = isset($rows['no.pe']);
		$negative = isset($rows[-1]);
		$ownOnSomePaths = isset($rows['maybe']);
		$joined = isset($this['form']['rows-0']);
	}

	public function removedBelow(): void
	{
		foreach ($this['form']['rows']->getContainers() as $row) {
			unset($row['gone']);
		}

		$removed = isset($this['form']['rows'][0]['gone']);
	}

	public function removedBelowALocal(): void
	{
		$form = new AppForm();
		$form->addDynamic('local', static function (FormContainer $row): void {
			$row->addText('field');
		});
		unset($form['local'][0]['field']);
		$removed = isset($form['local'][0]['field']);
	}

	public function ofAReplicatorOnSomePaths(): void
	{
		$form = new AppForm();
		if (rand(0, 1) === 1) {
			$form->addDynamic('rows', static function (FormContainer $row): void {
				$row->addText('name');
			});
		}

		$row = isset($form['rows'][0]);
	}

	/** Own children of the replicator under the name of a row and under another one */
	public function ownChildren(): void
	{
		$form = new AppForm();
		$rows = $form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
		});
		$rows->addContainer('5')->addText('other');
		$rows->addContainer('head')->addText('title');
		$own = isset($form['rows'][5]['name']);
		$ownNamed = isset($form['rows']['head']['title']);
		$ownNamedWithout = isset($form['rows']['head']['name']);
	}

	/** The class may give no row, or its subclass alone creates one */
	public function notCreated(): void
	{
		$form = new AppForm();
		$factory = static function (Container $row): void {
			$row->addText('name');
		};
		$form['ahead'] = new RowsAddedAhead($factory);
		$form['refused'] = new RowsRefusedWhenRead($factory);
		$form['checked'] = new RowsCheckedByAnOverride($factory);
		$ahead = isset($form['ahead'][0]);
		$aheadBelow = isset($form['ahead'][0]['name']);
		$refused = isset($form['refused'][0]);
		$refusedBelow = isset($form['refused'][0]['name']);
		$checked = isset($form['checked'][0]);
	}

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$rows = $form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
			$row->addText('gone');
			if (rand(0, 1) === 1) {
				$row->addText('sometimes');
			}
		});
		if (rand(0, 1) === 1) {
			$rows->addSubmit('maybe', 'Maybe');
		}

		return $form;
	}

}
