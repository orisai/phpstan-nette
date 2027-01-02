<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Doubles\Support\Presenter\ListedPresenterFactory;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\LinkContainer;
use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Named\StartPage as NamedStartPage;

require_once __DIR__ . '/../../../../tests/autoload.php';

return new LinkContainer(new ListedPresenterFactory(['Start' => NamedStartPage::class]));
