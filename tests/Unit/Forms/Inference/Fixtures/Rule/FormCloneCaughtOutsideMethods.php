<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Forms\Form;
use Nette\NotImplementedException;

function formCloneCaughtReturn(Form $form): ?Form
{
	try {
		return clone $form;
	} catch (NotImplementedException $e) {
		return null;
	}
}

function formCloneCaughtAssign(Form $form): void
{
	try {
		$a = clone $form;
	} catch (NotImplementedException $e) {
	}

	try {
		$run = static fn (): Form => clone $form;
	} catch (NotImplementedException $e) {
	}
}

$inClosure = static function (Form $form): void {
	try {
		$b = clone $form;
	} catch (NotImplementedException $e) {
	}
};

$form = new Form();
try {
	$c = clone $form;
} catch (NotImplementedException $e) {
}

$d = clone $form;
