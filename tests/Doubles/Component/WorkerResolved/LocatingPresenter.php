<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\WorkerResolved;

abstract class LocatingPresenter extends \Nette\Application\UI\Presenter
{

	use LocatesTemplates;

}
