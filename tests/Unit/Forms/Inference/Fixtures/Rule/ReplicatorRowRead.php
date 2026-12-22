<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\InvalidArgumentException;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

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

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$rows = $form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
		});
		$rows->addSubmit('add', 'Add');

		return $form;
	}

}
