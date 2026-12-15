<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function OriPhpstan\Nette\Forms\Testing\dumpComponent;
use function PHPStan\dumpType;

final class CmIteratorChildrenFirst extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('a');

		return $form;
	}

}

final class CmIteratorChildrenSecond extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('b');

		return $form;
	}

}

final class CmIteratorChildren
{

	public function openChildren(string $name): void
	{
		$form = new AppForm();
		$form->addText('name');
		$form->addStarRating('rating');
		dumpType($form->getControls()); // => iterable<string, Nette\Forms\Control>
		dumpType($form->getComponents()); // => array<int|string, Nette\ComponentModel\IComponent>

		$nested = new AppForm();
		$nested->addText('name');
		$nested->addContainer('box')->addStarRating('rating');
		dumpType($nested->getControls()); // => iterable<string, Nette\Forms\Control>

		$openRows = new AppForm();
		$openRows->addText('name');
		$openRows->addDynamic('rep', static function (FormContainer $row): void {
			$row->addStarRating('x');
		});
		dumpType($openRows->getControls()); // => iterable<string, Nette\Forms\Control>

		$dynamicOwn = new AppForm();
		$rep = $dynamicOwn->addDynamic('rep', static function (FormContainer $row): void {
			$row->addText('x');
		});
		$rep->addText($name);
		dumpType($rep->getComponents()); // => array<int|string, Nette\ComponentModel\IComponent>
	}

	public function rows(): void
	{
		$form = new AppForm();
		$form->addText('name');
		$form->addDynamic('rep', static function (FormContainer $row): void {
			$row->addText('x');
		});
		dumpType($form->getControls()); // => iterable<string, Nette\Forms\Controls\TextInput>
		dumpType($form->getComponents()); // => array<int|string, Nette\Forms\Controls\TextInput|Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer>
	}

	public function opaqueSlot(): void
	{
		$form = new AppForm();
		$a = $form->addText('a');
		$c = $form->addText('c');
		$c->addConditionOn($a, $form::EQUAL, true)->setRequired();
		dumpType($form->getComponents()); // => array<int|string, Nette\Forms\Controls\TextInput>
		dumpType($form->getControls()); // => iterable<string, Nette\Forms\Controls\TextInput>
		dumpComponent($form->getComponent(...));
	}

	public function joinedLeaf(bool $branch): void
	{
		$form = new AppForm();
		if ($branch) {
			$form->addText('x');
		} else {
			$form->addContainer('x');
		}

		dumpType($form->getComponent('x')); // => Nette\Forms\Controls\TextInput|Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{}
	}

	/**
	 * @param CmIteratorChildrenFirst|CmIteratorChildrenSecond $either
	 */
	public function unionOfOwners($either): void
	{
		dumpType($either->getComponents()); // => array<int|string, Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{a: string}>
	}

}
