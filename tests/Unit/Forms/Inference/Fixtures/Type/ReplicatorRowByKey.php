<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\Testing\assertType;

final class ReplicatorRowByKey
{

	private const ROW = 'Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{name: string}';

	/**
	 * @param int|string $either
	 */
	public function keys(int $int, string $string, $either): void
	{
		$form = new AppForm();
		$question = $form->addDynamic('question', static function (FormContainer $row): void {
			$row->addText('name');
		});
		$question->addSubmit('add');

		foreach ($form['question']->getContainers() as $id => $row) {
			assertType(self::ROW, $form['question'][$id]);
			assertType('Nette\Forms\Controls\TextInput', $form['question'][$id]['name']);
		}

		assertType(self::ROW, $form['question'][$int]);
		assertType(self::ROW, $form['question'][$string]);
		assertType(self::ROW, $form['question'][$either]);
		assertType(self::ROW, $form['question']->getComponent($either));
		assertType('Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton', $form['question']['add']);
	}

}
