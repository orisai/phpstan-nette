<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

use Nette\Application\UI\Control;

final class ProfileControl extends Control
{

	private ProfileBuilderFactory $builders;

	public function __construct(ProfileBuilderFactory $builders)
	{
		$this->builders = $builders;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/ProfileControl.latte');
		$this->template->render();
	}

	protected function createComponentProfileForm(): ServiceForm
	{
		return $this->builders->create()
			->setLang('cs')
			->setUserId(1)
			->create();
	}

}
