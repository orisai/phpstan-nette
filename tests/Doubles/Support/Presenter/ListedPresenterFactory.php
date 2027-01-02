<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Support\Presenter;

use LogicException;
use Nette\Application\InvalidPresenterException;
use Nette\Application\IPresenter;
use Nette\Application\IPresenterFactory;
use function class_exists;

/**
 * Creates the presenters of a list and has no inverse.
 */
final class ListedPresenterFactory implements IPresenterFactory
{

	/** @var array<string, string> */
	private array $classes;

	/**
	 * @param array<string, string> $classes
	 */
	public function __construct(array $classes)
	{
		$this->classes = $classes;
	}

	public function getPresenterClass(string &$name): string
	{
		if ($name === 'Broken') {
			throw new LogicException('The list is not loaded.');
		}

		$class = $this->classes[$name] ?? null;
		if ($class === null || !class_exists($class)) {
			throw new InvalidPresenterException("Cannot load presenter '$name'.");
		}

		return $class;
	}

	public function createPresenter(string $name): IPresenter
	{
		throw new LogicException('The analysis creates no presenter.');
	}

	/**
	 * @return array<string, string>
	 */
	public function getClasses(): array
	{
		return $this->classes;
	}

}
