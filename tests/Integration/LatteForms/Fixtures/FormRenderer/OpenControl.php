<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FormRenderer;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class OpenControl extends Control
{

	private FormConfigurator $configurator;

	public function __construct(FormConfigurator $configurator)
	{
		$this->configurator = $configurator;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/OpenControl.latte');
		$template->render();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');
		$form->setRenderer(new CardRenderer());
		$this->configurator->configure($form);

		return $form;
	}

}
