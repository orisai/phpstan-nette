<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\HandedForms;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

final class UntracedControl extends Control
{

	public function formatTemplateClass(): string
	{
		return DefaultTemplate::class;
	}

	/** @var array<string, Form> */
	public array $forms = [];

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->form = $this->forms['edit'];
		$template->render(__DIR__ . '/UntracedControl.latte');
	}

}
