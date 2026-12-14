<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * The sound half of the presenter axis: Presenter::getPresenterIfExists() returns $this, so a presenter handing the
 * factory itself makes both variables definite and this class.
 *
 * @property-read DefaultTemplate $template
 */
final class FactoryVarsPresenterRenderer extends Presenter
{

}
