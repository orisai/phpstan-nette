<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Container;

/**
 * The form BUILDER for the replicator fixtures that read it through ContainerModel, the channel
 * every .latte uses.
 */
final class FmReplicatorOwnChildControl extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$outer = $form->addContainer('outer');
		$rep = $outer->addDynamic('rep', static function (Container $row): void {
			$row->addText('x');
		});
		$rep->addSubmit('addNode', 'Add');

		return $form;
	}

}
