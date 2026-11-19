<?php declare(strict_types = 1);

use Latte\Engine;

require_once __DIR__ . '/../../../../../tests/autoload.php';

$engine = new Engine();
$engine->setContentType(Engine::CONTENT_TEXT);
$engine->getParser()->defaultSyntax = 'double';

return $engine;
