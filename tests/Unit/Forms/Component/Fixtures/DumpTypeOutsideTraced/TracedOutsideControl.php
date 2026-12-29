<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeOutsideTraced;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

/**
 * @orisai-nette-component-scope parent any
 */
final class TracedOutsideControl extends Control
{

	public function values(): void
	{
		dumpType($this['form']->getValues('array')); // => array{note: string, amount: int|string|null, own?: string, outside?: string}
	}

	public function shape(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{note: string, amount: int|string|null+validated(int|null), own?: string, outside?: string}
	}

	public function handleOwn(): void
	{
		$this['form']->addText('own');
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('note')->setRequired();
		$form->addInteger('amount')->setRequired();

		return $form;
	}

}
