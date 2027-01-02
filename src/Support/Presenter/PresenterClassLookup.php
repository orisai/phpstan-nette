<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Presenter;

use Nette\Application\InvalidPresenterException;
use Nette\Application\IPresenter;
use Nette\Application\IPresenterFactory;
use PHPStan\Reflection\ReflectionProvider;
use Throwable;
use function ltrim;
use function spl_autoload_register;
use function spl_autoload_unregister;

/**
 * The class any presenter factory creates for a name, asked of the factory without loading the presenter.
 */
final class PresenterClassLookup
{

	private ReflectionProvider $reflectionProvider;

	private bool $asking = false;

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * The first presenter class the factory looks for, or the last class it looks for in vain.
	 *
	 * @return string|null null where the factory refuses the name
	 * @throws UnknownPresenterClass
	 */
	public function classOf(IPresenterFactory $factory, string $name): ?string
	{
		$found = null;
		$missing = null;
		$loader = function (string $class) use (&$found, &$missing): void {
			if ($this->asking) {
				return;
			}

			$this->asking = true;
			try {
				$exists = $this->reflectionProvider->hasClass($class);
				$isPresenter = $exists
					&& $this->reflectionProvider->getClass($class)->implementsInterface(IPresenter::class);
			} finally {
				$this->asking = false;
			}

			if ($isPresenter) {
				$found ??= $class;

				throw new FoundPresenterClass();
			}

			if (!$exists) {
				$missing = $class;
			}
		};

		spl_autoload_register($loader, true, true);
		try {
			$class = $factory->getPresenterClass($name);

			return $found ?? ltrim($class, '\\');
		} catch (FoundPresenterClass $e) {
			return $found;
		} catch (InvalidPresenterException $e) {
			return $found ?? $missing;
		} catch (Throwable $e) {
			if ($found !== null) {
				return $found;
			}

			throw new UnknownPresenterClass($e->getMessage(), 0, $e);
		} finally {
			spl_autoload_unregister($loader);
		}
	}

}
