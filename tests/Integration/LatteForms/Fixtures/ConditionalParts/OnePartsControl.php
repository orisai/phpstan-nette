<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\ConditionalParts;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class OnePartsControl extends Control
{

	private bool $allowed = false;

	public function isAllowed(): bool
	{
		return $this->allowed;
	}

	public function render(): void
	{
		$template = $this->createTemplate();
		$template->setFile(__DIR__ . '/parts.latte');
		$template->allowed = $this->allowed;
		$template->render();
	}

	protected function createComponentEdit(): Form
	{
		$form = new Form();
		if ($this->isAllowed()) {
			$form->addText('first');
		}

		if ($this->allowed) {
			$form->addText('second');
		}

		$form->addContainer('box')->addText('inner');

		return $form;
	}

}
