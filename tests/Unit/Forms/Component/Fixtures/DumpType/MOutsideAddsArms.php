<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

final class MOutsideAddsArms extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('own');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function handleText(): void
	{
		$this['form']->addText('either');
	}

	public function handleCheck(): void
	{
		$this['form']->addCheckbox('either');
	}

	public function handleRedirecting(): void
	{
		$this['form']->addText('gone');
		$this->redirect('this');
	}

	public function render(): void
	{
		$this->tweak($this['form']);
	}

	private function tweak(ApplicationForm $form): void
	{
		$form->addInteger('fromHelper');
	}

	public function succeeded(ApplicationForm $form): void
	{
		dumpType($form->getValues('array')); // => array{own: string, either?: bool|string, gone?: string, ...<string, mixed>}
	}

	public function values(): void
	{
		dumpType($this['form']->getValues('array')); // => array{own: string, either?: bool|string, gone?: string, ...<string, mixed>}
	}

}
