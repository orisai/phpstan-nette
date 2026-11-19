<?php declare(strict_types = 1);

use Latte\ContentType;
use Latte\Engine;
use Nette\Bridges\ApplicationLatte\UIExtension;

require_once __DIR__ . '/../../../../../../tests/autoload.php';

$engine = new Engine();
$engine->setContentType(ContentType::Text);
$engine->setSyntax('double');
$engine->addExtension(new UIExtension(null));

return $engine;
