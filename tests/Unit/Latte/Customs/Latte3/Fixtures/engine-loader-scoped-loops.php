<?php declare(strict_types = 1);

use Latte\Engine;
use Latte\Feature;
use Nette\Bridges\ApplicationLatte\UIExtension;

require_once __DIR__ . '/../../../../../../tests/autoload.php';

$engine = new Engine();
$engine->setFeature(Feature::ScopedLoopVariables);
$engine->addExtension(new UIExtension(null));

return $engine;
