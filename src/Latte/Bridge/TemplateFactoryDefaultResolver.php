<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use Nette\Application\UI\TemplateFactory;
use Nette\Bridges\ApplicationLatte\TemplateFactory as BridgeTemplateFactory;
use Nette\DI\Container;
use OriPhpstan\Trace\Support\BootstrapFilesLoader;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionObject;
use ReflectionProperty;
use Throwable;
use function array_unique;
use function array_values;
use function file_get_contents;
use function get_class;
use function is_array;
use function is_file;
use function is_object;
use function is_string;
use function property_exists;
use function sort;
use function strlen;
use function strncmp;

/**
 * What the containers the configured loader returns say of the bridge TemplateFactory: its template class, which of
 * its optional dependencies are wired, and the types and code of their services; null without a loader or a factory.
 */
final class TemplateFactoryDefaultResolver
{

	public const KEY_USER = 'user';

	public const KEY_HTTP_REQUEST = 'httpRequest';

	private const WIRING_KEYS = [self::KEY_USER, self::KEY_HTTP_REQUEST];

	private ?string $containerLoaderFile;

	private ?BootstrapFilesLoader $bootstrapFilesLoader;

	private bool $resolved = false;

	private ?string $templateClass = null;

	/** @var array<string, class-string>|null */
	private ?array $wiring = null;

	/** @var list<string|null>|null */
	private ?array $serviceTypes = null;

	/** @var list<string>|null */
	private ?array $containerSources = null;

	public function __construct(?string $containerLoaderFile, ?BootstrapFilesLoader $bootstrapFilesLoader = null)
	{
		$this->containerLoaderFile = $containerLoaderFile;
		$this->bootstrapFilesLoader = $bootstrapFilesLoader;
	}

	public function resolve(): ?string
	{
		$this->load();

		return $this->templateClass;
	}

	/**
	 * The TemplateFactory dependencies the container wires (`$user`, `$httpRequest`), by key.
	 *
	 * @return array<string, class-string>|null null where there is no container to ask; empty where it wires neither
	 */
	public function resolveWiring(): ?array
	{
		$this->load();

		return $this->wiring;
	}

	/**
	 * @return list<string|null>|null the types of the services of every container the loader returns, null for a
	 *   service of no class type; null without a container
	 */
	public function resolveServiceTypes(): ?array
	{
		$this->load();

		return $this->serviceTypes;
	}

	/**
	 * @return list<string>|null the code of the class of every container the loader returns, naming the objects a setup
	 *   creates inline; null without a container or where one has no readable file
	 */
	public function resolveContainerSources(): ?array
	{
		$this->load();

		return $this->containerSources;
	}

	private function load(): void
	{
		if ($this->resolved) {
			return;
		}

		$this->resolved = true;
		$containers = $this->containers();
		if ($containers !== []) {
			$this->serviceTypes = self::serviceTypesOf($containers);
			$this->containerSources = self::sourcesOf($containers);
		}

		foreach ($containers as $container) {
			$factory = self::bridgeFactoryOf($container);
			if ($factory === null) {
				continue;
			}

			$templateClass = self::readProperty($factory, 'templateClass');
			$this->templateClass = is_string($templateClass) ? $templateClass : null;
			$this->wiring = self::readWiring($factory);

			return;
		}
	}

	/**
	 * @return list<Container>
	 */
	private function containers(): array
	{
		if ($this->containerLoaderFile === null || !is_file($this->containerLoaderFile)) {
			return [];
		}

		// The factory's dependencies may load only through an autoloader a bootstrap file registers.
		if ($this->bootstrapFilesLoader !== null) {
			$this->bootstrapFilesLoader->load();
		}

		try {
			$loaded = require $this->containerLoaderFile;
		} catch (Throwable $e) {
			return [];
		}

		if ($loaded instanceof Container) {
			$loaded = ['default' => $loaded];
		}

		if (!is_array($loaded)) {
			return [];
		}

		$containers = [];
		foreach ($loaded as $container) {
			if ($container instanceof Container) {
				$containers[] = $container;
			}
		}

		return $containers;
	}

	/**
	 * @param non-empty-list<Container> $containers
	 * @return list<string|null>
	 */
	private static function serviceTypesOf(array $containers): array
	{
		$types = [];
		foreach ($containers as $container) {
			foreach ((new ReflectionObject($container))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
				if (strlen($method->getName()) <= 13 || strncmp($method->getName(), 'createService', 13) !== 0) {
					continue;
				}

				$type = $method->getReturnType();
				$types[] = $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
			}
		}

		$types = array_values(array_unique($types));
		sort($types);

		return $types;
	}

	/**
	 * @param non-empty-list<Container> $containers
	 * @return list<string>|null
	 */
	private static function sourcesOf(array $containers): ?array
	{
		$sources = [];
		foreach ($containers as $container) {
			$file = (new ReflectionObject($container))->getFileName();
			$source = $file === false ? false : @file_get_contents($file);
			if ($source === false) {
				return null;
			}

			$sources[] = $source;
		}

		return $sources;
	}

	private static function bridgeFactoryOf(Container $container): ?BridgeTemplateFactory
	{
		try {
			$factory = $container->getByType(TemplateFactory::class, false);
		} catch (Throwable $e) {
			return null;
		}

		return $factory instanceof BridgeTemplateFactory ? $factory : null;
	}

	/**
	 * @return array<string, class-string>
	 */
	private static function readWiring(BridgeTemplateFactory $factory): array
	{
		$wiring = [];
		foreach (self::WIRING_KEYS as $key) {
			$value = self::readProperty($factory, $key);
			if (is_object($value)) {
				$wiring[$key] = get_class($value);
			}
		}

		return $wiring;
	}

	/**
	 * @return mixed
	 */
	private static function readProperty(BridgeTemplateFactory $factory, string $name)
	{
		// A property a vendor upgrade renames or drops reads as not wired, the conservative answer.
		if (!property_exists(BridgeTemplateFactory::class, $name)) {
			return null; // @codeCoverageIgnore every supported nette/application declares the three properties
		}

		$property = new ReflectionProperty(BridgeTemplateFactory::class, $name);
		$property->setAccessible(true);

		return $property->getValue($factory);
	}

}
