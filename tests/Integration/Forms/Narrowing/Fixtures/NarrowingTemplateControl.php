<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\Fixtures;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

final class NarrowingTemplateControl extends Control
{

	use NarrowingTemplateBuilding;

	private NarrowingTemplateFormFactory $generated;

	public function __construct(NarrowingTemplateFormFactory $generated)
	{
		$this->generated = $generated;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/narrowing.latte');
		$template->render();
	}

	protected function createComponentTraitForm(): Form
	{
		return $this->buildInTrait();
	}

	protected function createComponentStaticForm(): Form
	{
		return NarrowingTemplateMaker::make();
	}

	protected function createComponentGeneratedForm(): Form
	{
		return $this->generated->create();
	}

	protected function createComponentHelperForm(): Form
	{
		$form = new Form();
		$this->addField($form);

		return $form;
	}

	protected function createComponentDynamicForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
		})->addSubmit('addRow');
		$form->addSubmit('send');

		return $form;
	}

	public function addField(Form $form): void
	{
		$form->addText('fromHelper');
	}

}
