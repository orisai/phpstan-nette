<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

class ProfileBuilder extends BaseProfileBuilder
{

	private bool $locked;

	public function __construct(bool $locked)
	{
		$this->locked = $locked;
	}

	public function create(): ServiceForm
	{
		$factory = new OpenServiceFormFactory();
		$form = $factory->create();
		$form->addText('first_name')->setRequired();
		$form->addPassword('password');
		$form->addCheckboxList('township', null, [1 => 'One']);
		if ($this->locked) {
			$form['password']->setDisabled();
		}

		$gdpr = $form->addContainer('gdpr');
		$gdpr->addCheckbox('terms');

		return $form;
	}

}
