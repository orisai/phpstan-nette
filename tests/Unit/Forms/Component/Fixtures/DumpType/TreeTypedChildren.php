<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomReplicatorContainer;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;
use function rand;

final class TreeTypedLeaf extends Control
{

}

final class TreeTypedOtherLeaf extends Control
{

}

class TreeTypedChildren extends Control
{

	protected function createComponentConcrete(): Control
	{
		return new TreeTypedLeaf();
	}

	protected function createComponentBranches(): Control
	{
		$make = static function (): Control {
			$other = new TreeTypedOtherLeaf();

			return $other;
		};
		if (rand(0, 1) === 1) {
			return new TreeTypedLeaf();
		}

		return $make();
	}

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('field');
		$box = $form->addContainer('box');
		$box->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
		});

		return $form;
	}

	protected function createComponentOverridden(): Control
	{
		return new TreeTypedLeaf();
	}

	public function go(): void
	{
		dumpType($this['concrete']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\TreeTypedLeaf
		dumpType($this->getComponent('concrete')); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\TreeTypedLeaf
		dumpType($this->getComponent('concrete', false)); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\TreeTypedLeaf|null
		dumpType($this['branches']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\TreeTypedLeaf|Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\TreeTypedOtherLeaf
		dumpType($this['form']['field']); // => Nette\Forms\Controls\TextInput
		dumpType($this['form']['box']['rows'] instanceof CustomReplicatorContainer); // => true
		dumpType($this['form']['box']['rows']); // => array<int, Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{name: string}>
	}

}

final class TreeTypedOverride extends TreeTypedChildren
{

	protected function createComponentOverridden(): Control
	{
		return new TreeTypedOtherLeaf();
	}

	public function read(): void
	{
		dumpType($this['overridden']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\TreeTypedOtherLeaf
		dumpType($this['concrete']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\TreeTypedLeaf
	}

}
