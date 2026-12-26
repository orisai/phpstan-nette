<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

abstract class TracedExportControl extends Control
{

	abstract protected function createComponentExport(): Form;

}
