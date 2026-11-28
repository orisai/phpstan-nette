<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\Support\IMServiceScriptControlFactory;
use function PHPStan\dumpType;

// A file-level script whose form a control's method builds, the control created by a generated factory the script takes
// from the DI container a bootstrap it includes defines.

require_once __DIR__ . '/../Support/mServiceScriptBootstrap.php';

/**
 * Dependencies from bootstrap
 *
 * @var \Nette\DI\Container $container
 */

/** @var IMServiceScriptControlFactory $controlFactory */
$controlFactory = $container->getByType(IMServiceScriptControlFactory::class);

$form = $controlFactory->create()
	->createForm(isset($_GET['id']) ? 'project' : null);

dumpType($container); // => Nette\DI\Container
dumpType($form['action']); // => Nette\Forms\Controls\HiddenField
dumpType($form['enabled']); // => Nette\Forms\Controls\Checkbox
dumpType($form['commentary']['visible']); // => Nette\Forms\Controls\Checkbox
dumpType($form['type']); // => Nette\Forms\Controls\SelectBox
dumpType($form['name']); // => Nette\Forms\Controls\TextInput
