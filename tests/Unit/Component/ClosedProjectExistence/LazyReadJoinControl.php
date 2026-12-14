<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\ClosedProjectExistence;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/** A child a factory creates, read on one path before a join: after the join a read gives the child it held there. */
final class LazyReadJoinControl extends Control
{

	public function read(bool $condition): void
	{
		if ($condition) {
			$this['form']->addText('name');
		}

		$this['form']['name']->getName();
		if ($condition) {
			$this->addComponent(new Form(), 'other');
		}

		$this['other']->getName();
		$this['nope']->getName();
	}

	protected function createComponentForm(): Form
	{
		return new Form();
	}

}
