<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Support\Presenter;

use Nette\Application\IPresenterFactory;
use OriPhpstan\Nette\Support\Presenter\PresenterNaming;
use function array_search;

/**
 * Names the presenters of a ListedPresenterFactory, and one class wrongly.
 */
final class ListedPresenterNaming implements PresenterNaming
{

	public const WRONGLY_NAMED = 'App\WronglyNamedPresenter';

	public function getPresenterName(string $class, IPresenterFactory $factory): ?string
	{
		if ($class === self::WRONGLY_NAMED) {
			return 'Listed';
		}

		$name = $factory instanceof ListedPresenterFactory ? array_search($class, $factory->getClasses(), true) : false;

		return $name === false ? null : $name;
	}

}
