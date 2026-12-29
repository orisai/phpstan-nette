<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Doubles\Component\Access\App\OrderForm;

function fillOrder(OrderForm $form): void
{
	$form->setDefaults([]);
}
