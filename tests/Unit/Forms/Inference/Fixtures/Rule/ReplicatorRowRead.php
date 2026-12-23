<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Nette\InvalidArgumentException;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Tests\OriPhpstan\Nette\Unit\Forms\Support\RowsAddedAhead;
use function rand;

final class ReplicatorRowRead extends Control
{

	public function literalReads(): void
	{
		$this['form']['rows'][0]['name']->setRequired();
		$this['form']['rows']['0']->getComponents();
		$this['form']['rows-1-name']->setRequired();
		$this['form']['rows']->getComponent('2')->getComponents();
		$this['form']->getComponent('rows-3')->getComponents();
		$rows = $this['form']['rows'];
		$rows['first']['name']->setRequired();
	}

	public function known(int $id): void
	{
		$rows = $this['form']['rows'];
		foreach ($rows->getContainers() as $row) {
			$row['name']->setRequired();
		}

		$rows[$id]['name']->setRequired();
		$rows['add']->setCaption('Add');
		if (isset($rows[0])) {
			$rows[0]['name']->setRequired();
		}

		if (!isset($rows['1'])) {
			return;
		}

		$rows['1']['name']->setRequired();
		$rows[2] ?? null;
		if ($rows->getComponent('3', false) !== null) {
			$rows['3']['name']->setRequired();
		}

		try {
			$rows['4']['name']->setRequired();
		} catch (InvalidArgumentException $e) {
			return;
		}
	}

	public function created(): void
	{
		$rows = $this['form']['rows'];
		$rows->createOne('5');
		$rows['5']->getComponents();
		$rows['6']['name']->setRequired();
	}

	public function local(): void
	{
		$form = new AppForm();
		$form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
		});
		$form['rows'][0]['name']->setRequired();
	}

	/** The row exists, what is below it is judged on the row */
	public function belowTheRow(): void
	{
		$this['form']['rows'][0]['nope'];
		$this['form']['rows-0-nope'];
		$this['form']['rows']['0-nope'];
		$this['form']['rows']->getComponent('0-nope');
		$this['form']['rows'][0]['sometimes'];
		$this['form']['rows-0-sometimes'];
		$this['form']['rows']['no.pe'];
	}

	public function ofAReplicatorOnSomePaths(bool $flag): void
	{
		$form = new AppForm();
		if ($flag) {
			$form->addDynamic('rows', static function (FormContainer $row): void {
				$row->addText('name');
			});
		}

		$form['rows-0-name'];
	}

	/** No read creates a row */
	public function rowsAddedAhead(): void
	{
		$form = new AppForm();
		$form['rows'] = new RowsAddedAhead(static function (Container $row): void {
			$row->addText('name');
		});
		$form['rows'][0]['name'];
		$form['rows-0-name'];
		$form['rows']->getComponent('1');
		if (isset($form['rows'][2])) {
			$form['rows'][2]['name'];
		}
	}

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$rows = $form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
			if (rand(0, 1) === 1) {
				$row->addText('sometimes');
			}
		});
		$rows->addSubmit('add', 'Add');

		return $form;
	}

}
