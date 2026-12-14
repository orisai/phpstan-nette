<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;

/**
 * A plain component on the inherited vendor createTemplate(): the factory is handed this instance, so $control is
 * definite and this class, $presenter is runtime attachment state.
 *
 * @property-read DefaultTemplate $template
 */
final class FactoryVarsControlRenderer extends Control
{

}
