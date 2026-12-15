<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Closure;
use Nette\Application\UI\Control;
use Nette\ComponentModel\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

final class CmUnreadableHopsBox extends Container
{

}

final class CmUnreadableHopsFactoryOwner extends Control
{

	protected function createComponent(string $name): ?AppForm
	{
		return null;
	}

	public function argumentlessHop(): void
	{
		dumpType($this->getComponent()->getComponent('a')); // => Nette\ComponentModel\IComponent
	}

}

final class CmUnreadableHopsStayIComponent extends Control
{

	protected function createComponentBox(): CmUnreadableHopsBox
	{
		return new CmUnreadableHopsBox();
	}

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('a');
		$form->addContainer('box')->addText('b');

		return $form;
	}

	/**
	 * @param 'a'|'b' $either
	 */
	public function hops(string $either): void
	{
		$form = new AppForm();
		$form->addText('a');
		$form->addText('b');
		$form->addContainer('box')->addText('c');
		dumpType($form->getComponent()); // => Nette\ComponentModel\IComponent
		dumpType($form->getComponent()->getComponent('a')); // => *ERROR*
		dumpType($form[]->getComponent('a')); // => *ERROR*
		dumpType($form->getComponent($either)); // => Nette\Forms\Controls\TextInput
		dumpType($form->getComponent('a b')); // => *ERROR*
		dumpType($form->{'getComponent'}('box')->getValues()); // => Nette\Utils\ArrayHash{c: string}
		dumpType(${'form'}->getComponent('a')); // => Nette\ComponentModel\IComponent
	}

	public function hosts(): void
	{
		dumpType($this['box']->getComponent('x')); // => Nette\ComponentModel\IComponent
		dumpType($this['form']['box']->getComponent('x y')); // => *ERROR*
	}

}

/**
 * @param-closure-this AppForm $fn
 */
function cmUnreadableHopsBind(Closure $fn): void
{
}

cmUnreadableHopsBind(function (): void {
	dumpType($this->getComponent('a')); // => Nette\ComponentModel\IComponent
});
