<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Mapping;

use Nette\Application\PresenterFactory;
use OriPhpstan\Nette\Support\Presenter\PresenterNames;
use OriPhpstan\Nette\Support\Presenter\UnknownPresenterClass;
use ReflectionProperty;
use function is_array;
use function is_string;
use function property_exists;

/**
 * The presenter mapping and the link aliases of one container's presenter factory.
 */
final class PresenterMapping
{

	private PresenterNames $names;

	public function __construct(PresenterNames $names)
	{
		$this->names = $names;
	}

	/**
	 * The class the presenter factory looks for, or null where it refuses the name before.
	 *
	 * @throws UnknownPresenterClass
	 */
	public function classOf(string $presenter): ?string
	{
		return $this->names->classOf($presenter);
	}

	/**
	 * The presenter name of a class: the one the factory maps back to it.
	 */
	public function nameOf(string $class): ?string
	{
		return $this->names->nameOf($class);
	}

	/**
	 * The destination an alias stands for (nette/application 3.2 and newer).
	 *
	 * @return string|null null where the alias is not defined
	 */
	public function alias(string $alias): ?string
	{
		$aliases = $this->aliases();

		return $aliases[$alias] ?? null;
	}

	/**
	 * @return array<string, string>
	 */
	private function aliases(): array
	{
		$factory = $this->names->getFactory();
		if (!$factory instanceof PresenterFactory || !property_exists(PresenterFactory::class, 'aliases')) {
			return [];
		}

		$property = new ReflectionProperty(PresenterFactory::class, 'aliases');
		$property->setAccessible(true);
		$aliases = $property->getValue($factory);
		if (!is_array($aliases)) {
			return []; // @codeCoverageIgnore Nette keeps the aliases in an array
		}

		$result = [];
		foreach ($aliases as $alias => $destination) {
			if (is_string($destination)) {
				$result[(string) $alias] = $destination;
			}
		}

		return $result;
	}

}
