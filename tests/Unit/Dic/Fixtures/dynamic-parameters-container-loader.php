<?php declare(strict_types = 1);

use Nette\DI\Compiler;

require_once __DIR__ . '/../../../../tests/autoload.php';

$compiler = new Compiler();
$compiler->addConfig(['parameters' => ['stat' => 1]]);
$compiler->setDynamicParameterNames(['dyn']);
$class = 'DynamicParametersContainer' . str_replace('.', '', uniqid('', true));
eval($compiler->setClassName($class)->compile());

return ['dynamic' => new $class(['dyn' => 'x'])];
