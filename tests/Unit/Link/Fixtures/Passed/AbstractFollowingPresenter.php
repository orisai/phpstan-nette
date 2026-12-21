<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Passed;

use Nette\Application\UI\Presenter;

abstract class AbstractFollowingPresenter extends Presenter
{

	abstract protected function read(): void;

}
