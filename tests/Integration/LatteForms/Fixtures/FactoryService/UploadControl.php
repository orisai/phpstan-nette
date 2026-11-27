<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

use Nette\Forms\Container;
use Nette\Forms\Controls\SubmitButton;

class UploadControl extends FormHolderControl
{

	/** @var array<callable> */
	public array $onBeforeCancel = [];

	private bool $admin;

	private bool $paid;

	public function __construct(OpenServiceFormFactory $formFactory, bool $admin, bool $paid)
	{
		parent::__construct($formFactory);
		$this->admin = $admin;
		$this->paid = $paid;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/UploadControl.latte');
		$this->template->render();
	}

	protected function createComponentForm(): ServiceForm
	{
		$form = $this->formFactory->create();
		$form->addHidden('id');
		$form->addText('invoice', 'Invoice')->setRequired()
			->setHtmlAttribute('data-link', $this->link('check!'));
		$bank = $form->addContainer('bank');
		$bank->addText('account_number', 'Account');
		$bank->addText('pre_account_number', 'Prefix');
		if ($this->admin) {
			$bank->addButton('refresh', 'Refresh');
			$form->addSelect('state', 'State', [1 => 'New']);
			$cancel = $form->addSubmit('cancel', 'Back')->setValidationScope([]);
			$cancel->onClick[] = function (SubmitButton $button): void {
				$this->onBeforeCancel($button->getForm());
			};
		}

		$form->addUpload('upload', 'File');
		if (!$this->paid) {
			$form->addSubmit('save', 'Save');
		} else {
			foreach ($form->getComponents() as $component) {
				if ($component instanceof SubmitButton || $component instanceof Container) {
					continue;
				}

				$component->setParent(null);
			}
		}

		$form->onSuccess[] = [$this, 'process'];
		$form->onError[] = static function (ServiceForm $form): void {
			$form->getPresenter()->redirect('this');
		};

		return $form;
	}

	public function handleCheck(): void
	{
		// The signal the invoice field links to.
	}

	public function process(ServiceForm $form): void
	{
		// The form's success handler.
	}

}
