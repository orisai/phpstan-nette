<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeOutside;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;
use function PHPStan\dumpType;

/**
 * @orisai-nette-component-scope parent add form-extra TextInput
 * @orisai-nette-component-scope parent add form-box Container
 * @orisai-nette-component-scope parent remove form-note
 * @orisai-nette-component-scope parent change form-amount
 * @orisai-nette-component-scope anyone write|read|handle form
 */
final class NamedOutsideControl extends Control
{

	public function values(): void
	{
		dumpType($this['form']->getValues('array')); // => array{note?: string, amount?: int|string|null, own?: string, extra?: string|null, box?: array<string, mixed>}
	}

	public function shape(): void
	{
		dumpType($this['form']); // => Nette\Application\UI\Form{note?: string, amount: int|string|null+validated(int|string|null), own?: string, extra?: string|null, box?: Nette\Forms\Container{…+unknown(allowed_outside)}}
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
