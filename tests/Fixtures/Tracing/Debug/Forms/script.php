<?php declare(strict_types = 1);

use Nette\Forms\Form;
use function OriPhpstan\Nette\Tracing\Testing\dumpTrace;

$form = new Form();
$form->addText('name');
include $_SERVER['DOCUMENT_ROOT'] . '/bootstrap.php';
dumpTrace($form);
