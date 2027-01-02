<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Presenter;

use Nette\Application\IPresenterFactory;

/**
 * The presenter names of an application whose presenter factory maps names to classes its own way.
 */
interface PresenterNaming
{

	/**
	 * The name the factory creates a presenter class by; one it does not map back to the class is not used.
	 *
	 * @param IPresenterFactory $factory the presenter factory of the application's container
	 * @return string|null null where the class has no name
	 */
	public function getPresenterName(string $class, IPresenterFactory $factory): ?string;

}
