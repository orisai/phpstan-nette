<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Toolkit;

use Nette\Application\UI\Component;
use Nette\Application\UI\Presenter;

/**
 * nette/application 3.3.0 runs a component factory only under a presenter.
 */
final class UnderPresenter
{

	/**
	 * @template T of Component
	 * @param T $component
	 * @return T
	 */
	public static function attach(Component $component): Component
	{
		$presenter = new class extends Presenter {

		};
		PresenterFactory::inject($presenter);
		$presenter->addComponent($component, 'attached');

		return $component;
	}

}
