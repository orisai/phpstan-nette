<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function PHPStan\dumpType;

/** setItems() of another method may have run or not: the control reads a key of either items, and nothing opens */
final class ChoiceItemsSetOutsideTheBuilder extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addSelect('direct', 'Direct', [1 => 'One']);
		$form->addSelect('alias', 'Alias', [1 => 'One']);
		$form->addSelect('typed', 'Typed', [1 => 'One']);
		$form->addSelect('untouched', 'Untouched', [1 => 'One']);
		$form->addMultiSelect('multi', 'Multi', [1 => 'One']);
		$form->addContainer('box')->addSelect('nested', 'Nested', [1 => 'One']);
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	/**
	 * @param array<string, string> $items
	 */
	public function handleLoad(array $items): void
	{
		$this['form']['direct']->setItems(['a' => 'A']);
		$form = $this['form'];
		$form['alias']->setItems(['b' => 'B']);
		$form['typed']->setItems($items);
		$form->getComponent('multi')->setItems(['c' => 'C']);
		$this['form']['box']['nested']->setItems(['d' => 'D']);
	}

	public function succeeded(AppForm $form): void
	{
		dumpType($form->getValues('array')); // => array{direct: 1|'a'|null, alias: 1|'b'|null, typed: 1|string|null, untouched: 1|null, multi: list<1>|list<'c'>, box: array{nested: 1|'d'|null}}
	}

}
