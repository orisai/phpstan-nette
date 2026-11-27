<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\Application\UI\Template;

/**
 * @property-read OpenServiceFormFactory $formFactory
 */
abstract class FormHolderControl extends Control
{

	private OpenServiceFormFactory $formFactory;

	private string $fullName = '';

	public function __construct(OpenServiceFormFactory $formFactory)
	{
		$this->formFactory = $formFactory;
		$this->monitor(Presenter::class, function (): void {
			$this->fullName = $this->lookupPath();
		});
	}

	public function getFullName(): string
	{
		return $this->fullName;
	}

	protected function createTemplate(?string $class = null): Template
	{
		$template = parent::createTemplate();
		$template->errors = $this['form']->getErrors();

		return $template;
	}

	public function getFormFactory(): OpenServiceFormFactory
	{
		return $this->formFactory;
	}

	abstract protected function createComponentForm(): ServiceForm;

}
