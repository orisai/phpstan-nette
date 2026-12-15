<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures\FixtureFailingContainer;
use Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures\FixturePlainEngineContainer;

require_once __DIR__ . '/../../../../../tests/autoload.php';

return [
	'notAContainer' => new stdClass(),
	'unreadable' => new FixtureFailingContainer(true),
	'failingFactory' => new FixtureFailingContainer(false),
	'fixture' => new FixturePlainEngineContainer(),
];
