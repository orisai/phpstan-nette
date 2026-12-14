<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\Template;

/**
 * The control-side properties natively typed without a default, as newer nette/application versions spell them.
 */
class FactoryVarsTypedControlTemplateReplica extends Template
{

	public ?Control $control;

	public ?Presenter $presenter;

}
