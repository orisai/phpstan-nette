<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

use Nette\Application\UI\Control;

abstract class CooperationControl extends Control
{

	protected bool $sk;

	private ServiceFormFactory $formFactory;

	public function __construct(ServiceFormFactory $formFactory, bool $sk)
	{
		$this->formFactory = $formFactory;
		$this->sk = $sk;
	}

	abstract protected function buildTypeFields(ServiceForm $form): void;

	abstract protected function getFormTemplateFile(): string;

	public function formatTemplateClass(): string
	{
		return CooperationTemplate::class;
	}

	public function render(): void
	{
		$this->template->setFile($this->getFormTemplateFile());
		$this->template->render();
	}

	protected function addConfirmation(ServiceForm $form): void
	{
		$form->addCheckbox('confirmation', 'Confirm')->setRequired();
	}

	protected function createComponentForm(): ServiceForm
	{
		$form = $this->formFactory->createForm();
		$form->addHidden('type', 'cooperation');
		$this->addPerson($form);
		$this->addAddress($form);
		$this->buildTypeFields($form);
		$form->addSubmit('send', 'Save');
		if ($this->sk) {
			$form->reset();
		}

		$form->onSuccess[] = [$this, 'process'];

		return $form;
	}

	public function process(ServiceForm $form): void
	{
		// The form's success handler.
	}

	private function addPerson(ServiceForm $form): void
	{
		$person = $form->addContainer('person');
		$person->addText('title', 'Title');
		$person->addText('name', 'Name')->setRequired();
		if ($this->sk) {
			$form->addText('maiden_name', 'Maiden name')->setRequired();
		}

		$form->addText('birthday', 'Birthday')->setRequired();
		if (!$this->sk) {
			return;
		}

		$form->addText('born_place', 'Born place');
	}

	private function addAddress(ServiceForm $form): void
	{
		$address = $form->addContainer('address');
		$address->addText('street', 'Street')->setRequired();
		$address->addText('city', 'City');
	}

}
