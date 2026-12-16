<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\GlobalForms;

use Nette\Forms\Form;

function addGlobal(): void
{
	global $globalForm;
	$globalForm->addText('b');
}

function addGlobals(): void
{
	$GLOBALS['globalForm']->addText('c');
}

function replaceGlobal(): void
{
	global $globalForm;
	$globalForm = new Form();
	$globalForm->addText('e');
}
