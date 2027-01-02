<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Presenter;

use Nette\Application\IPresenterFactory;
use Nette\Application\PresenterFactory;
use ReflectionMethod;
use ReflectionProperty;
use Throwable;
use function array_key_exists;
use function is_string;
use function ltrim;
use function method_exists;
use function preg_match;
use function strcasecmp;
use function strtolower;

/**
 * The presenter names and classes of one container's presenter factory, every answer confirmed by the factory itself.
 */
final class PresenterNames
{

	private const NAME = '#^[a-zA-Z\x7f-\xff][a-zA-Z0-9\x7f-\xff:]*$#D';

	/** The methods by which factories other than Nette's name a class. */
	private const INVERSES = ['unformatPresenterClass', 'formatMappedPresenterName'];

	private IPresenterFactory $factory;

	private PresenterClassLookup $lookup;

	/** @var iterable<PresenterNaming> */
	private iterable $namings;

	/** @var array<string, string|UnknownPresenterClass|null> */
	private array $classes = [];

	/** @var array<string, string|null> */
	private array $names = [];

	/**
	 * @param iterable<PresenterNaming> $namings
	 */
	public function __construct(IPresenterFactory $factory, PresenterClassLookup $lookup, iterable $namings)
	{
		$this->factory = $factory;
		$this->lookup = $lookup;
		$this->namings = $namings;
	}

	/**
	 * The class the factory looks for.
	 *
	 * @return string|null null where the factory refuses the name
	 * @throws UnknownPresenterClass
	 */
	public function classOf(string $name): ?string
	{
		if (!array_key_exists($name, $this->classes)) {
			try {
				$this->classes[$name] = $this->askClass($name);
			} catch (UnknownPresenterClass $e) {
				$this->classes[$name] = $e;
			}
		}

		$class = $this->classes[$name];
		if ($class instanceof UnknownPresenterClass) {
			throw $class;
		}

		return $class;
	}

	/**
	 * The name the factory creates a class by: the first one given for it that the factory maps to the class.
	 */
	public function nameOf(string $class): ?string
	{
		$class = ltrim($class, '\\');
		$key = strtolower($class);
		if (!array_key_exists($key, $this->names)) {
			$this->names[$key] = null;
			foreach ($this->candidates($class) as $name) {
				if ($this->isNameOf($name, $class)) {
					$this->names[$key] = $name;

					break;
				}
			}
		}

		return $this->names[$key];
	}

	/**
	 * Whether Nette's presenter factory takes the name.
	 */
	public static function isValidName(string $name): bool
	{
		return preg_match(self::NAME, $name) === 1;
	}

	public function getFactory(): IPresenterFactory
	{
		return $this->factory;
	}

	private function askClass(string $name): ?string
	{
		if (!$this->formatsAsNette()) {
			return $this->lookup->classOf($this->factory, $name);
		}

		if (!self::isValidName($name)) {
			return null;
		}

		try {
			return ltrim($this->factory->formatPresenterClass($name), '\\');
		} catch (Throwable $e) {
			throw new UnknownPresenterClass($e->getMessage(), 0, $e);
		}
	}

	/**
	 * Whether the factory looks for the class its formatPresenterClass() gives, as Nette's getPresenterClass() does.
	 *
	 * @phpstan-assert-if-true PresenterFactory $this->factory
	 */
	private function formatsAsNette(): bool
	{
		return $this->factory instanceof PresenterFactory
			&& (new ReflectionMethod($this->factory, 'getPresenterClass'))->getDeclaringClass()->getName()
				=== PresenterFactory::class;
	}

	private function isNameOf(string $name, string $class): bool
	{
		try {
			return strcasecmp((string) $this->classOf($name), $class) === 0;
		} catch (UnknownPresenterClass $e) {
			return false;
		}
	}

	/**
	 * The names of a class by the factory, by the project, by the masks of Nette's factory, and the class itself.
	 *
	 * @return iterable<string>
	 */
	private function candidates(string $class): iterable
	{
		foreach (self::INVERSES as $method) {
			$name = $this->ownInverse($method, $class);
			if ($name !== null) {
				yield $name;
			}
		}

		foreach ($this->namings as $naming) {
			$name = $naming->getPresenterName($class, $this->factory);
			if ($name !== null) {
				yield $name;
			}
		}

		if ($this->factory instanceof PresenterFactory) {
			$property = new ReflectionProperty(PresenterFactory::class, 'mapping');
			$property->setAccessible(true);
			/** @var array<string, array{string, string, string}> $mapping */
			$mapping = $property->getValue($this->factory);

			yield from MaskedPresenterNames::candidates($class, $mapping);
		}

		yield $class;
	}

	/**
	 * Nette's own inverse, deprecated and gone since nette/application 3.2, is not asked.
	 */
	private function ownInverse(string $method, string $class): ?string
	{
		if (!method_exists($this->factory, $method)) {
			return null;
		}

		$reflection = new ReflectionMethod($this->factory, $method);
		if (
			!$reflection->isPublic()
			|| $reflection->getNumberOfRequiredParameters() > 1
			|| $reflection->getDeclaringClass()->getName() === PresenterFactory::class
		) {
			return null;
		}

		try {
			$name = $reflection->invoke($reflection->isStatic() ? null : $this->factory, $class);
		} catch (Throwable $e) {
			return null;
		}

		return is_string($name) ? $name : null;
	}

}
