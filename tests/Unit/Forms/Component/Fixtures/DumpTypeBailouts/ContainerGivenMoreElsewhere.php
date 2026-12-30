<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

// What another method adds to a container of a form, the form may hold; its other containers stay as they were built.
final class ContainerGivenMoreElsewhere extends Control
{

	public function render(): void
	{
		dumpType($this['followed']); // => Nette\Application\UI\Form{other: Nette\Forms\Container{own: string}, in: Nette\Forms\Container{late?: string, below: Nette\Forms\Container{own: string}}}
		dumpType($this['followed']->getValues('array')); // => array{other: array{own: string}, in: array{late?: string, below: array{own: string}}}
	}

	public function handleFollowed(): void
	{
		$this['followed']['in']->addText('late');
	}

	protected function createComponentFollowed(): Form
	{
		return $this->form();
	}

	private function form(): Form
	{
		$form = new Form();
		$form->addContainer('other')->addText('own');
		$form->addContainer('in')->addContainer('below')->addText('own');

		return $form;
	}

}
