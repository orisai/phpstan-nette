<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\App;

use Nette\Forms\Container;

function fillWithNote(Container $form): void
{
	$form->setDefaults(['note' => 'x']);
}
