<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\MultiplierForm;
use function PHPStan\dumpType;

final class CmReplicatorReceiverReads
{

	public function heldReplicator(int $i, string $name): void
	{
		$form = new AppForm();
		$rep = $form->addDynamic('rep', static function (FormContainer $row): void {
			$row->addText('name');
		});
		$rep->addSubmit('add');
		$rep->addContainer('own')->addText('x');
		$rep->addDynamic('inner', static function (FormContainer $row): void {
			$row->addText('deep');
		});
		dumpType($rep->getComponent('add')); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton
		dumpType($rep->getComponent($name)->getComponent('name')); // => Nette\Forms\Controls\TextInput
		dumpType($rep->getComponent($i, false)->getComponent('name')); // => Nette\Forms\Controls\TextInput
		dumpType($rep->getComponent('own', false)->getComponent('x')); // => Nette\Forms\Controls\TextInput
		dumpType($rep->getComponent('own', false)->getComponent($name)); // => Nette\ComponentModel\IComponent
		dumpType($rep->getComponent('inner', false)->getComponent('0')); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{deep: string}
	}

	public function emptyRow(string $name): void
	{
		$form = new AppForm();
		$form->addDynamic('rep', static function (FormContainer $row): void {
		});
		dumpType($form->getComponent('rep')->getComponent($name)); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{}
		dumpType($form->getComponent('rep')->getComponent($name)->getComponent('x')); // => *ERROR*
	}

	/**
	 * @param callable(Container): void $factory
	 */
	public function unresolvedRowFactory(callable $factory): void
	{
		$form = new MultiplierForm();
		$form->addMultiplier('rep', $factory);
		dumpType($form['rep']); // => Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\Multiplier
		dumpType($form['rep']->getComponents()); // => array<int|string, Nette\ComponentModel\IComponent>
	}

}
