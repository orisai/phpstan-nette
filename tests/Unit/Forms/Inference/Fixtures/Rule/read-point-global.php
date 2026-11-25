<?php declare(strict_types = 1);

// Outside a namespace PHPStan keys `false` as `\false`: `getComponent($name, false) !== null` still guards, as in a
// compiled template. A script built and read at the top level reads the names added before it.

function readPointGuardOutsideANamespace(bool $flag): void
{
	$form = new \Nette\Forms\Form();
	$form->addSubmit('send');
	if ($flag) {
		$form->addSubmit('cancel');
	}

	if ($form->getComponent('cancel', false) !== null) {
		$form['cancel']->getValue();
	}

	$form['cancel']->getValue();
}

$scriptForm = new \Nette\Forms\Form();
$reporting = $scriptForm->addContainer('reporting');
$reporting->addCheckbox('setup');
if (rand(0, 1) === 1) {
	$reporting->addCheckbox('group');
	$scriptForm['reporting']['group']->getValue();
}

if (isset($_POST['send'])) {
	$values = $scriptForm->getValues();
	$reporting = $values['reporting'];
}

echo $scriptForm['reporting']['setup']->getValue();
echo $scriptForm['reporting']['group']->getValue();
