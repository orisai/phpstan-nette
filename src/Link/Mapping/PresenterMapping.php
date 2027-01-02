<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Mapping;

use Nette\Application\PresenterFactory;
use OriPhpstan\Nette\Support\PresenterNames;
use ReflectionProperty;
use Throwable;
use function array_key_exists;
use function is_array;
use function is_string;
use function ltrim;
use function preg_match;
use function property_exists;
use function strtolower;

/**
 * The presenter mapping and the link aliases of one container's presenter factory.
 */
final class PresenterMapping
{

	private const NAME = '#^[a-zA-Z\x7f-\xff][a-zA-Z0-9\x7f-\xff:]*$#D';

	private PresenterFactory $factory;

	/** @var array<string, string|null> */
	private array $names = [];

	public function __construct(PresenterFactory $factory)
	{
		$this->factory = $factory;
	}

	/**
	 * The class Nette looks for, or null where it refuses the name before.
	 */
	public function classOf(string $presenter): ?string
	{
		if (preg_match(self::NAME, $presenter) !== 1) {
			return null;
		}

		try {
			return ltrim($this->factory->formatPresenterClass($presenter), '\\');
		} catch (Throwable $e) {
			return null; // @codeCoverageIgnore the name is checked as Nette checks it
		}
	}

	/**
	 * The presenter name of a class: the name the mapping formats back to it.
	 */
	public function nameOf(string $class): ?string
	{
		$key = strtolower($class);
		if (!array_key_exists($key, $this->names)) {
			$this->names[$key] = $this->reverse(ltrim($class, '\\'));
		}

		return $this->names[$key];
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
		if (!property_exists(PresenterFactory::class, 'aliases')) {
			return [];
		}

		$property = new ReflectionProperty(PresenterFactory::class, 'aliases');
		$property->setAccessible(true);
		$aliases = $property->getValue($this->factory);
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

	private function reverse(string $class): ?string
	{
		$mappingProperty = new ReflectionProperty(PresenterFactory::class, 'mapping');
		$mappingProperty->setAccessible(true);
		/** @var array<string, array{string, string, string}> $mapping */
		$mapping = $mappingProperty->getValue($this->factory);

		foreach (PresenterNames::candidates($class, $mapping) as $name) {
			if (strtolower((string) $this->classOf($name)) === strtolower($class)) {
				return $name;
			}
		}

		return null;
	}

}
