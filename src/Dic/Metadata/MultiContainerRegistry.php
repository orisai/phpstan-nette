<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Metadata;

use LogicException;
use Nette\DI\Container;
use OriPhpstan\Nette\Dic\Cache\ContainerValueExtension;
use OriPhpstan\Nette\Support\BootstrapFilesLoader;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\ObjectWithoutClassType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_key_exists;
use function array_key_first;
use function array_keys;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function in_array;
use function is_array;
use function is_file;
use function is_int;
use function is_string;
use function ksort;
use function ltrim;
use function sprintf;
use function strtolower;

final class MultiContainerRegistry
{

	private ?string $loaderFile;

	/** @var array<string, ContainerMetadata>|null */
	private ?array $metadata = null;

	/** @var array<string, list<array{string, string, string}>>|null */
	private ?array $servicesByClass = null;

	/** @var array<string, Type> */
	private array $parametersTypeBySubset = [];

	private ParameterTypeWidener $widener;

	private ?BootstrapFilesLoader $bootstrapFilesLoader;

	public function __construct(?string $loaderFile, ?BootstrapFilesLoader $bootstrapFilesLoader = null)
	{
		$this->loaderFile = $loaderFile;
		$this->bootstrapFilesLoader = $bootstrapFilesLoader;
		$this->widener = new ParameterTypeWidener();
	}

	public function isActive(): bool
	{
		return $this->loaderFile !== null;
	}

	/**
	 * @return list<string>
	 */
	public function getProfiles(): array
	{
		return array_keys($this->load());
	}

	/**
	 * @return list<string>
	 */
	public function getContainerFilePaths(): array
	{
		return array_values(array_unique($this->getContainerFilesByProfile()));
	}

	/**
	 * @return array<string, string>
	 */
	public function getContainerFilesByProfile(): array
	{
		$paths = [];

		foreach ($this->load() as $profile => $metadata) {
			$paths[$profile] = $metadata->getFilePath();
		}

		return $paths;
	}

	public function resolveProfiles(Type $receiverType, ?DependencyTracker $tracker = null): ?ReceiverResolution
	{
		$classNames = $receiverType->getObjectClassNames();

		if ($classNames === []) {
			return null;
		}

		// Known + base mix: a union member widens to all profiles, a base-classed accessory (marker)
		// intersected with a known class does not.
		$coversBase = in_array(Container::class, $classNames, true)
			&& $receiverType->isSuperTypeOf(new ObjectType(Container::class))->yes();

		$this->track($tracker, 'resolveProfilesFor', [$classNames, $coversBase]);

		return $this->resolveProfilesFor($classNames, $coversBase);
	}

	/**
	 * @param list<string> $classNames
	 */
	public function resolveProfilesFor(array $classNames, bool $coversBase): ?ReceiverResolution
	{
		$profilesByClassName = [];

		foreach ($this->load() as $profile => $metadata) {
			$profilesByClassName[$metadata->getClassName()][] = $profile;
		}

		$hasBase = false;
		$known = [];

		foreach ($classNames as $className) {
			if ($className === Container::class) {
				$hasBase = true;
			} elseif (isset($profilesByClassName[$className])) {
				foreach ($profilesByClassName[$className] as $profile) {
					$known[$profile] = true;
				}
			} else {
				return null;
			}
		}

		if ($hasBase && ($known === [] || $coversBase)) {
			return new ReceiverResolution(true, $this->getProfiles());
		}

		return new ReceiverResolution(false, array_keys($known));
	}

	/**
	 * @param list<string> $profiles
	 * @return array<string, bool>
	 */
	public function getServiceExistence(
		string $name,
		bool $recursiveAliases,
		array $profiles,
		?DependencyTracker $tracker = null
	): array
	{
		$this->track($tracker, __FUNCTION__, [$name, $recursiveAliases, $profiles]);
		$existence = [];

		foreach ($this->loadSubset($profiles) as $profile => $metadata) {
			$existence[$profile] = $recursiveAliases
				? $metadata->hasServiceRecursive($name)
				: $metadata->hasService($name);
		}

		return $existence;
	}

	/**
	 * The services of a class in every profile, each with its profile, its name and the file of the compiled container.
	 *
	 * @return list<array{string, string, string}>
	 */
	public function getServicesOfClass(string $className): array
	{
		if ($this->servicesByClass === null) {
			$this->servicesByClass = [];
			foreach ($this->load() as $profile => $metadata) {
				foreach ($metadata->getServiceNames() as $name) {
					$type = $metadata->getServiceTypeName($name);
					if ($type !== null) {
						$this->servicesByClass[strtolower(
							ltrim($type, '\\'),
						)][] = [$profile, $name, $metadata->getFilePath()];
					}
				}
			}
		}

		return $this->servicesByClass[strtolower(ltrim($className, '\\'))] ?? [];
	}

	/**
	 * @param list<string> $profiles
	 */
	public function getResolvedServiceMethodName(
		string $name,
		bool $recursiveAliases,
		array $profiles,
		?DependencyTracker $tracker = null
	): ?string
	{
		$this->track($tracker, __FUNCTION__, [$name, $recursiveAliases, $profiles]);
		$methodNames = [];

		foreach ($this->loadSubset($profiles) as $metadata) {
			$resolved = $recursiveAliases
				? $metadata->resolveNameRecursive($name)
				: $metadata->resolveName($name);

			if ($resolved === null || $resolved === '') {
				continue;
			}

			$methodNames[Container::getMethodName($resolved)] = true;
		}

		if (count($methodNames) !== 1) {
			return null;
		}

		return array_key_first($methodNames);
	}

	/**
	 * @param list<string> $profiles
	 */
	public function getServiceType(
		string $name,
		bool $recursiveAliases,
		array $profiles,
		?DependencyTracker $tracker = null
	): ?Type
	{
		$this->track($tracker, __FUNCTION__, [$name, $recursiveAliases, $profiles]);
		$types = [];

		foreach ($this->loadSubset($profiles) as $metadata) {
			$typeName = $recursiveAliases
				? $metadata->getServiceTypeNameRecursive($name)
				: $metadata->getServiceTypeName($name);

			if ($typeName !== null) {
				$types[] = new ObjectType($typeName);
			} elseif ($recursiveAliases ? $metadata->hasServiceRecursive($name) : $metadata->hasService($name)) {
				$types[] = new ObjectWithoutClassType();
			}
		}

		if ($types === []) {
			return null;
		}

		return TypeCombinator::union(...$types);
	}

	/**
	 * @param list<string> $profiles
	 * @return array<string, string>|null
	 */
	public function getServiceTypeNames(
		string $name,
		bool $recursiveAliases,
		array $profiles,
		?DependencyTracker $tracker = null
	): ?array
	{
		$this->track($tracker, __FUNCTION__, [$name, $recursiveAliases, $profiles]);
		$names = [];

		foreach ($this->loadSubset($profiles) as $profile => $metadata) {
			$typeName = $recursiveAliases
				? $metadata->getServiceTypeNameRecursive($name)
				: $metadata->getServiceTypeName($name);

			if ($typeName !== null) {
				$names[$profile] = $typeName;
			} elseif ($recursiveAliases ? $metadata->hasServiceRecursive($name) : $metadata->hasService($name)) {
				return null;
			}
		}

		return $names;
	}

	/**
	 * @param list<string> $profiles
	 * @return array<string, TypeLookupResult>
	 */
	public function getTypeLookup(string $className, array $profiles, ?DependencyTracker $tracker = null): array
	{
		$this->track($tracker, __FUNCTION__, [$className, $profiles]);
		$results = [];

		foreach ($this->loadSubset($profiles) as $profile => $metadata) {
			$buckets = $metadata->getWiring()[$className] ?? null;

			if ($buckets === null) {
				$results[$profile] = new TypeLookupResult(false, [], []);

				continue;
			}

			ksort($buckets);

			$allNames = [];

			foreach ($buckets as $bucketNames) {
				foreach (array_values($bucketNames) as $bucketName) {
					$allNames[] = $bucketName;
				}
			}

			$results[$profile] = new TypeLookupResult(true, array_values($buckets[0] ?? []), $allNames);
		}

		return $results;
	}

	/**
	 * @param list<string> $profiles
	 * @return array<string, bool>
	 */
	public function getTagExistence(string $tag, array $profiles, ?DependencyTracker $tracker = null): array
	{
		$this->track($tracker, __FUNCTION__, [$tag, $profiles]);
		$existence = [];

		foreach ($this->loadSubset($profiles) as $profile => $metadata) {
			$existence[$profile] = array_key_exists($tag, $metadata->getTags());
		}

		return $existence;
	}

	/**
	 * @param list<string> $profiles
	 */
	public function getTagValueType(string $tag, array $profiles, ?DependencyTracker $tracker = null): ?Type
	{
		$this->track($tracker, __FUNCTION__, [$tag, $profiles]);
		$widened = [];

		foreach ($this->loadSubset($profiles) as $metadata) {
			$tags = $metadata->getTags();

			if (!array_key_exists($tag, $tags)) {
				continue;
			}

			foreach ($tags[$tag] as $value) {
				$widened[] = $this->widener->widen($value);
			}
		}

		if ($widened === []) {
			return null;
		}

		return TypeCombinator::union(...$widened);
	}

	/**
	 * @param list<string> $profiles
	 */
	public function getMergedParametersType(array $profiles, ?DependencyTracker $tracker = null): Type
	{
		$this->track($tracker, __FUNCTION__, [$profiles]);
		$subsetKey = implode("\x00", $profiles);

		if (isset($this->parametersTypeBySubset[$subsetKey])) {
			return $this->parametersTypeBySubset[$subsetKey];
		}

		$parameterSets = [];
		$dynamic = false;

		foreach ($this->loadSubset($profiles) as $metadata) {
			$parameterSets[] = $metadata->getParameters();
			$dynamic = $dynamic || $metadata->hasDynamicParameters();
		}

		$merged = $this->mergeValueSets($parameterSets);
		if ($dynamic) {
			$merged = self::opened($merged);
		}

		return $this->parametersTypeBySubset[$subsetKey] = $merged;
	}

	/**
	 * @param list<string> $profiles
	 * @return array<string, ContainerMetadata>
	 */
	private function loadSubset(array $profiles): array
	{
		$all = $this->load();
		$subset = [];

		foreach ($profiles as $profile) {
			if (!array_key_exists($profile, $all)) {
				throw new LogicException(sprintf('Unknown DIC profile "%s".', $profile));
			}

			$subset[$profile] = $all[$profile];
		}

		return $subset;
	}

	/**
	 * @param list<mixed> $arguments
	 */
	private function track(?DependencyTracker $tracker, string $query, array $arguments): void
	{
		if ($tracker !== null) {
			$tracker->trackValueDependency(
				ContainerValueExtension::class,
				ContainerValueExtension::key($query, $arguments),
			);
		}
	}

	/**
	 * @return array<string, ContainerMetadata>
	 */
	private function load(): array
	{
		if ($this->metadata !== null) {
			return $this->metadata;
		}

		if ($this->loaderFile === null || !is_file($this->loaderFile)) {
			throw new LogicException(
				sprintf('DIC container loader file "%s" does not exist.', (string) $this->loaderFile),
			);
		}

		// The coordinator values the tracked answers before PHPStan runs %bootstrapFiles%; the loaded
		// container may need an autoloader only they register.
		if ($this->bootstrapFilesLoader !== null) {
			$this->bootstrapFilesLoader->load();
		}

		$containers = require $this->loaderFile;

		if ($containers instanceof Container) {
			$containers = ['default' => $containers];
		}

		if (!is_array($containers) || $containers === []) {
			throw $this->invalidLoaderResult();
		}

		$factory = new ContainerMetadataFactory();
		$metadata = [];

		foreach ($containers as $profile => $container) {
			if (!is_string($profile) || !$container instanceof Container) {
				throw $this->invalidLoaderResult();
			}

			$metadata[$profile] = $factory->fromContainer($profile, $container);
		}

		unset($containers);

		return $this->metadata = $metadata;
	}

	private function invalidLoaderResult(): LogicException
	{
		return new LogicException(sprintf(
			'DIC container loader "%s" must return a Nette\DI\Container or a non-empty array of Nette\DI\Container instances keyed by profile name.',
			$this->loaderFile,
		));
	}

	// A container computing parameters on their first read has keys no snapshot enumerates (ruling 2026-11-19).
	private static function opened(Type $parameters): Type
	{
		$arrays = $parameters->getConstantArrays();
		if (count($arrays) !== 1) {
			return $parameters;
		}

		$builder = ConstantArrayTypeBuilder::createFromConstantArray($arrays[0]);
		$builder->makeUnsealed(new StringType(), new MixedType());

		return $builder->getArray();
	}

	/**
	 * @param list<mixed> $values
	 */
	private function mergeValueSets(array $values): Type
	{
		if (count($values) > 1 && $this->allArrays($values)) {
			return $this->mergeArrayValueSets($values);
		}

		$widened = [];

		foreach ($values as $value) {
			$widened[] = $this->widener->widen($value);
		}

		return TypeCombinator::union(...$widened);
	}

	/**
	 * @param list<mixed> $values
	 */
	private function allArrays(array $values): bool
	{
		foreach ($values as $value) {
			if (!is_array($value)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param list<array<mixed>> $values
	 */
	private function mergeArrayValueSets(array $values): Type
	{
		$builder = ConstantArrayTypeBuilder::createEmpty();
		$keys = [];

		foreach ($values as $array) {
			foreach (array_keys($array) as $key) {
				$keys[$key] = true;
			}
		}

		if ($keys === []) {
			return new ArrayType(new MixedType(), new MixedType());
		}

		foreach (array_keys($keys) as $key) {
			$subValues = [];

			foreach ($values as $array) {
				if (array_key_exists($key, $array)) {
					$subValues[] = $array[$key];
				}
			}

			$builder->setOffsetValueType(
				is_int($key) ? new ConstantIntegerType($key) : new ConstantStringType($key),
				$this->mergeValueSets($subValues),
				count($subValues) < count($values),
			);
		}

		return $builder->getArray();
	}

}
