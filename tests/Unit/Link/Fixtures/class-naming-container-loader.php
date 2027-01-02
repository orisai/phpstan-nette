<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Doubles\Support\Presenter\ClassNamingPresenterFactory;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\LinkContainer;

require_once __DIR__ . '/../../../../tests/autoload.php';

return new LinkContainer(new ClassNamingPresenterFactory('Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Named\\'));
