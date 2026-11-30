<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\TemplateRows;

use Kdyby\Replicator\Container as Replicator;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class UnresolvedRowsControl extends Control
{

	/** @var callable */
	private $rowFactory;

	public function __construct(callable $rowFactory)
	{
		$this->rowFactory = $rowFactory;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/UnresolvedRowsControl.latte');
		$this->template->render();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form['rows'] = new Replicator($this->rowFactory);

		return $form;
	}

}
