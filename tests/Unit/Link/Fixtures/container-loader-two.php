<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\LinkContainer;

require_once __DIR__ . '/../../../../tests/autoload.php';

return [
	'web' => new LinkContainer('Tests\OriPhpstan\Nette\Unit\Link\Fixtures\*Module\*Presenter'),
	'api' => new LinkContainer('Tests\OriPhpstan\Nette\Unit\Link\Fixtures\AdminModule\*Presenter'),
];
