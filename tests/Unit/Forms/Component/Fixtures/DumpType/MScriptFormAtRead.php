<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

// A form a script builds at its top level is the form the script holds at the read (the trace), not the one it holds at
// its end.
$form = new ApplicationForm();
$box = $form->addContainer('box');
$box->addText('first');
dumpType($form['box']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{first: string}
$box->addText('second');
dumpType($form['box']); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{first: string, second: string}
