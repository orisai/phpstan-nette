<?php declare(strict_types = 1);

use Latte\Engine;
use Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures\FixtureInvokableFilter;

require_once __DIR__ . '/../../../../../tests/autoload.php';

$engine = new Engine();
$engine->addFilter('invokable', new FixtureInvokableFilter());
$engine->addFilterLoader(static fn (string $name): ?string => $name === 'native' ? 'strtoupper' : null);

return $engine;
