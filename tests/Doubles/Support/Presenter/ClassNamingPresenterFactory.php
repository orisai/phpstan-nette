<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Support\Presenter;

use LogicException;
use Nette\Application\InvalidPresenterException;
use Nette\Application\IPresenter;
use Nette\Application\IPresenterFactory;
use function class_exists;
use function is_subclass_of;
use function preg_match;
use function str_replace;

/**
 * Maps `Admin:Home` to `<base>\Admin\HomePage`, takes a class for a name too and names a class itself.
 */
final class ClassNamingPresenterFactory implements IPresenterFactory
{

	private string $base;

	public function __construct(string $base)
	{
		$this->base = $base;
	}

	public function getPresenterClass(string &$name): string
	{
		$class = class_exists($name) ? $name : $this->base . str_replace(':', '\\', $name) . 'Page';
		if (!class_exists($class) || !is_subclass_of($class, IPresenter::class)) {
			throw new InvalidPresenterException("Cannot load presenter '$name'.");
		}

		return $class;
	}

	public function createPresenter(string $name): IPresenter
	{
		throw new LogicException('The analysis creates no presenter.');
	}

	public function formatMappedPresenterName(string $class): ?string
	{
		$base = str_replace('\\', '\\\\', $this->base);

		return preg_match("~^$base(.+)Page$~D", $class, $matches) === 1 ? str_replace('\\', ':', $matches[1]) : null;
	}

}
