<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Doubles\Component\Access\App\OrderForm;

$form = new OrderForm();
$form->setDefaults([]);

/** @var OrderForm $included */
$included->setDefaults([]);

fillOrder($form);
