<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

/**
 * A container nested deeper than the projection follows exists, open for what it holds.
 */
final class ContainersPastNestingBound extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$c1 = $form->addContainer('c1');
		$c2 = $c1->addContainer('c2');
		$c3 = $c2->addContainer('c3');
		$c4 = $c3->addContainer('c4');
		$c5 = $c4->addContainer('c5');
		$c6 = $c5->addContainer('c6');
		$c7 = $c6->addContainer('c7');
		$c8 = $c7->addContainer('c8');
		$c8->addText('x');
		$c9 = $c8->addContainer('c9');
		$c9->addText('y');
		$c8->addDynamic('rep', static function (FormContainer $row): void {
			$row->addText('z');
		});

		return $form;
	}

	public function go(): void
	{
		dumpType($this['form']['c1']['c2']['c3']['c4']['c5']['c6']['c7']['c8']['c9']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer
		dumpType($this['form']['c1']['c2']['c3']['c4']['c5']['c6']['c7']['c8']['rep']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomRepeaterContainer
		dumpType($this['form']->getValues('array')); // => array{c1: array{c2: array{c3: array{c4: array{c5: array{c6: array{c7: array{c8: array{x: string, c9: array<string, mixed>, rep: array<string, mixed>}}}}}}}}}
	}

}
