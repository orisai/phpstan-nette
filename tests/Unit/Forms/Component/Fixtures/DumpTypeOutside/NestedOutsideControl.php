<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeOutside;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use function PHPStan\dumpType;

/**
 * @orisai-nette-component-scope parent remove form-address-street
 * @orisai-nette-component-scope parent change form-address-town
 * @orisai-nette-component-scope parent remove form-contact
 */
final class NestedOutsideControl extends Control
{

	public function values(): void
	{
		dumpType($this['form']->getValues('array')); // => array{address: array{street?: string, town?: int|string|null, zip: string}, contact?: array{mail?: string}}
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$address = $form->addContainer('address');
		$address->addText('street')->setRequired();
		$address->addInteger('town')->setRequired();
		$address->addText('zip')->setRequired();
		$form->addContainer('contact')->addText('mail')->setRequired();

		return $form;
	}

}
