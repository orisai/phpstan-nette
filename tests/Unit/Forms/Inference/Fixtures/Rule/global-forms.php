<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\GlobalForms;

use Nette\Forms\Form;

$globalForm = new Form();
$globalForm->addText('a');
addGlobal();
addGlobals();
$globalForm['a'];
$globalForm['b'];
$globalForm['c'];
$globalForm['d'];
replaceGlobal();
$globalForm['e'];
$globalForm = new Form();
addAfterInner();
$globalForm['z'];
$globalForm['a'];
