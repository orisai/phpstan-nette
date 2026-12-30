<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Container;

final class RenamedSourceReads extends Control
{

	public function handleVariable(): void
	{
		$source = $this['first'];
		/** @var Container $given */
		$given = $source;
		$source = $this['second'];
		$given['one'];
		$given['two'];
	}

	public function handleName(): void
	{
		$name = 'first';
		/** @var Container $given */
		$given = $this[$name];
		$name = 'second';
		$given['one'];
		$given['two'];
	}

	public function handleItem(): void
	{
		$list = [$this['first']];
		/** @var Container $given */
		$given = $list[0];
		$list[0] = $this['second'];
		$given['one'];
		$given['two'];
	}

	public function handleKept(): void
	{
		$source = $this['first'];
		/** @var Container $given */
		$given = $source;
		$source->addText('three');
		$given['one'];
		$given['two'];
	}

	protected function createComponentFirst(): Form
	{
		$form = new Form();
		$form->addText('one');

		return $form;
	}

	protected function createComponentSecond(): Form
	{
		$form = new Form();
		$form->addText('two');

		return $form;
	}

}
