<?php declare(strict_types = 1);

use Nette\DI\Compiler;

require_once __DIR__ . '/../../../../tests/autoload.php';

$compiler = new Compiler();
$compiler->setDynamicParameterNames(['0']);
$class = 'NumberedDynamicParametersContainer' . str_replace('.', '', uniqid('', true));
eval($compiler->setClassName($class)->compile());

return ['dynamic' => new $class()];
