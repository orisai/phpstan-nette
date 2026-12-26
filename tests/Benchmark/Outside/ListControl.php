<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Benchmark\Outside;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function count;

/**
 * The base every list extends; the presenter's factory declares no more than it.
 */
abstract class ListControl extends Control
{

	abstract protected function addFilters(Form $form): void;

	public function render(): void
	{
		$this->template->count = count($this['form']->getComponents());
		$this->template->render(__DIR__ . '/list.latte');
	}

	public function saved(Form $form): void
	{
		$values = $form->getValues();
		$this->flashMessage((string) $values->name);
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name')->setRequired();
		$form->addSelect('owner', null, []);
		$form->addSelect('state', null, []);
		$this->addFilters($form);
		$form->onSuccess[] = [$this, 'saved'];

		return $form;
	}

}
