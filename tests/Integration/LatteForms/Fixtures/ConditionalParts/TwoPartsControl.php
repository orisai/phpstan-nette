<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\ConditionalParts;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class TwoPartsControl extends Control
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
		$factory = new PartsFormFactory();
		if ($this->allowed) {
			return $factory->createPlain();
		}

		return $factory->create();
	}

}
