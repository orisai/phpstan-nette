<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Integration\Latte\Integration\Fixtures\Locator\DefaultTemplateFactoryContainer;

require_once __DIR__ . '/../../../../../autoload.php';

return [
	'fixture' => new DefaultTemplateFactoryContainer(),
];
