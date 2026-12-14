<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use Nette\Application\UI\Control;
use function PHPStan\dumpType;

final class ReplicatorOwnChildResolvesToItsType extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$rep = $form->addDynamic('rows', static function (FormContainer $c): void {
			$c->addText('field');
		});
		$rep->addSubmit('addNode', 'Add');

		return $form;
	}

	public function go(int $i): void
	{
		// A control added straight onto the replicator holder resolves to THAT control, not the
		// row.
		dumpType($this['form']['rows']['addNode']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\CustomSendButton

		// A runtime integer offset resolves to the row's own field, beside the own child read
		// above.
		dumpType($this['form']['rows'][$i]['field']); // => Nette\Forms\Controls\TextInput
	}

}
