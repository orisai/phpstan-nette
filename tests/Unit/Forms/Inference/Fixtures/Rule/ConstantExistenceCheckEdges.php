<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

final class ConstantExistenceCheckEdges
{

	/**
	 * @param list<string> $names
	 */
	public function withoutAName(array $names): void
	{
		$form = new AppForm();
		$form->addText('a');
		$form->offsetExists(...$names);
	}

	public function aRowOfAReplicator(): void
	{
		$form = new AppForm();
		$form->addDynamic('rows', static function (FormContainer $c): void {
			$c->addText('x');
		});
		$holder = $form['rows'];
		isset($holder['nope']);
		isset($holder['0']);
	}

}
