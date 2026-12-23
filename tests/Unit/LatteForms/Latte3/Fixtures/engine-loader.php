<?php declare(strict_types = 1);

use Latte\Engine;
use Nette\Bridges\FormsLatte\FormsExtension;
use Tests\OriPhpstan\Nette\Unit\LatteForms\Latte3\Fixtures\NameBeforeCheckExtension;

require_once __DIR__ . '/../../../../../tests/autoload.php';

$engine = new Engine();
$engine->addExtension(new FormsExtension());
$engine->addExtension(new NameBeforeCheckExtension());

return $engine;
