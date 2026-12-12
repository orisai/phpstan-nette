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

// Same optional orisai.nette.dic.containerLoader seam as Customs\EngineSource: no loader file (or any failure
// on the way to a bridge TemplateFactory) degrades to null, which drops the factory-default rung
// of the template-class resolution ladder.
//
// Two values come off the SAME single container load. The template class answers the resolution
// ladder's fallback rung; the WIRING answers the vendor's other injection condition, `$value !==
// null`: TemplateFactory's own $user/$httpRequest are nullable only because nette/security and
// nette/http integration are optional, so whether an application wires them is not readable from
// the constructor signature at all - only from the container it compiled. Both are live-container
// reads no analysed file reflects, so both belong to a cache envelope rather than a file hash (see
// PhpFactsCache::isFresh() for the facts half and LatteTemplateValueExtension for the
// template-scope half). The types of the services of the containers it loads and their code tell
// which objects a container may give (TemplatePropertyJudge::registered(), in the key of the
// judge's build).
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

	// null is "there is no container to ask", which is NOT the same answer as an empty array ("the
	// container is there and wires neither"): the first must fall back to the conservative,
	// container-free verdict, the second is positive evidence that the dependency is absent.

	/**
	 * @return array<string, class-string>|null
	 */
	public function resolveWiring(): ?array
	{
		$this->load();

		return $this->wiring;
	}

	// The types of the services of every container the loader returns, null for a service of no class type; null without
	// a container.

	/**
	 * @return list<string|null>|null
	 */
	public function resolveServiceTypes(): ?array
	{
		$this->load();

		return $this->serviceTypes;
	}

	// The code of the class of every container the loader returns, where an object a setup creates inline is named; null
	// without a container or where one has no readable file.

	/**
	 * @return list<string>|null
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

		// The factory is created on first ask, and its dependencies may be loadable only through an
		// autoloader a bootstrap file registers: without it the coordinator's restore() would answer
		// differently from the workers.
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
		// A vendor upgrade renaming or dropping one of these degrades to "not wired", the
		// conservative direction - and breaks TemplateFactoryInjectionParityTest, which pins the
		// names against the installed vendor rather than letting the degradation pass silently.
		if (!property_exists(BridgeTemplateFactory::class, $name)) {
			return null;
		}

		$property = new ReflectionProperty(BridgeTemplateFactory::class, $name);
		$property->setAccessible(true);

		return $property->getValue($factory);
	}

}
