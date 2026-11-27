<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

final class ContractControl extends CooperationControl
{

	private PhoneBoxFactory $phoneFactory;

	public function __construct(ServiceFormFactory $formFactory, PhoneBoxFactory $phoneFactory, bool $sk)
	{
		parent::__construct($formFactory, $sk);
		$this->phoneFactory = $phoneFactory;
	}

	protected function getFormTemplateFile(): string
	{
		return __DIR__ . '/ContractControl.latte';
	}

	protected function buildTypeFields(ServiceForm $form): void
	{
		$form['phone'] = $this->phoneFactory->create(true);
		$form->addText('ico', 'ICO')->setRequired();
		if ($this->sk) {
			$form->addText('business_name', 'Business name');
		}
	}

}
