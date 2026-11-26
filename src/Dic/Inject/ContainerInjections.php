<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use Nette\Application\IPresenter;
use Nette\DI\Container;
use OriPhpstan\Nette\Dic\Metadata\ContainerMetadata;
use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use PHPStan\Reflection\ReflectionProvider;
use Throwable;
use function array_key_exists;
use function array_keys;
use function file_get_contents;
use function get_class;
use function in_array;
use function is_string;
use function strpos;
use function strtolower;
use function substr;

/**
 * @phpstan-import-type Site from InjectionSites
 */
// Which inject members the compiled containers set on objects of a class (docs/internals/dic.md#inject-members): the
// objects they create of the class or of a subclass — a service, an object a generated factory creates — and the
// members each gets. A subclass is read from the container's wiring where it lists every type of every service (the
// default `di › export › types: true`) and from reflection otherwise and for what a factory creates. Without a container
// loader, for a presenter (nette/application injects every presenter it creates: a registered one through the inject
// tag its extension adds, on 3.1 and 3.2 an unregistered one through callInjects()), for a class a first-party
// callInjects() may reach, and where a container does not create the object itself, every member counts as injected.
final class ContainerInjections
{

	private MultiContainerRegistry $registry;

	private CallInjectsIndex $calls;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, array{array<string, Site>, list<Site>}> */
	private array $sites = [];

	/** @var array<string, array<string, array<string, true>>|null> */
	private array $wiringNames = [];

	/** @var array<string, array<string, true>> */
	private array $ancestors = [];

	/** @var array<string, InjectAnswer> */
	private array $answers = [];

	public function __construct(
		MultiContainerRegistry $registry,
		CallInjectsIndex $calls,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->registry = $registry;
		$this->calls = $calls;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function isActive(): bool
	{
		return $this->registry->isActive();
	}

	public function answerFor(string $className): InjectAnswer
	{
		$key = strtolower($className);
		if (isset($this->answers[$key])) {
			return $this->answers[$key];
		}

		if (!$this->registry->isActive()) {
			return $this->answers[$key] = InjectAnswer::assumed('no container loader');
		}

		try {
			return $this->answers[$key] = $this->resolve($className);
		} catch (Throwable $e) {
			return $this->answers[$key] = InjectAnswer::assumed('unavailable:' . get_class($e));
		}
	}

	private function resolve(string $className): InjectAnswer
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return InjectAnswer::assumed('unknown class');
		}

		$class = $this->reflectionProvider->getClass($className);
		if ($class->is(IPresenter::class)) {
			return InjectAnswer::assumed('presenter');
		}

		foreach ($this->calls->facts() as [$file, , $classes]) {
			foreach ($classes as $object) {
				if ($object === CallInjectsIndex::ANY || $this->related($object, $className)) {
					return InjectAnswer::assumed(InjectAnswer::CALL_INJECTS . ' in ' . $file);
				}
			}
		}

		$sites = [];
		foreach ($this->registry->getMetadataByProfile() as $profile => $metadata) {
			[$services, $products] = $this->sitesOf($metadata->getFilePath());
			$wired = $this->wiringNames($metadata, $services);
			$methods = [];
			foreach ($metadata->getServiceNames() as $name) {
				$method = strtolower(Container::getMethodName($name));
				$methods[$method] = $name;
				$site = $services[$method] ?? null;
				if ($site === null || $site[1] === null) {
					continue;
				}

				$type = $metadata->getServiceTypeName($name);
				$isOf = $wired !== null && $type !== null && strtolower($type) === strtolower($site[1])
					? isset($wired[strtolower($className)][$name])
					: $this->isA($site[1], $className);
				if (!$isOf) {
					continue;
				}

				if ($site[3] || isset($site[2][InjectionSites::ALL])) {
					return InjectAnswer::assumed('service ' . $name . ' (' . $profile . ')');
				}

				$sites[] = [$profile, "service '" . $name . "'", array_keys($site[2])];
			}

			foreach ($products as [$label, $productClass, $members, $doubt]) {
				if ($productClass === null || !$this->isA($productClass, $className)) {
					continue;
				}

				[$method, $created] = self::split($label);
				$factory = $methods[strtolower($method)] ?? $method;
				if ($doubt || isset($members[InjectionSites::ALL])) {
					return InjectAnswer::assumed('factory ' . $factory . ' (' . $profile . ')');
				}

				$sites[] = [$profile, "factory '" . $factory . "' " . $created, array_keys($members)];
			}
		}

		return InjectAnswer::ofSites($sites);
	}

	/**
	 * @return array{string, string}
	 */
	private static function split(string $label): array
	{
		$at = (int) strpos($label, '::');

		return [substr($label, 0, $at), substr($label, $at + 2)];
	}

	/**
	 * @return array{array<string, Site>, list<Site>}
	 */
	private function sitesOf(string $file): array
	{
		if (!isset($this->sites[$file])) {
			$code = @file_get_contents($file);
			$this->sites[$file] = is_string($code) ? InjectionSites::extract($code) : [[], []];
		}

		return $this->sites[$file];
	}

	// The services of each type by the container's wiring, or null where it does not list every service under its own
	// type (a restricted `di › export › types`), so it may omit types too.

	/**
	 * @param array<string, Site> $services
	 * @return array<string, array<string, true>>|null
	 */
	private function wiringNames(ContainerMetadata $metadata, array $services): ?array
	{
		$file = $metadata->getFilePath();
		if (isset($this->wiringNames[$file]) || array_key_exists($file, $this->wiringNames)) {
			return $this->wiringNames[$file];
		}

		$names = [];
		foreach ($metadata->getWiring() as $type => $buckets) {
			foreach ($buckets as $bucket) {
				foreach ($bucket as $name) {
					$names[strtolower($type)][$name] = true;
				}
			}
		}

		foreach ($metadata->getServiceNames() as $name) {
			$type = $metadata->getServiceTypeName($name);
			$site = $services[strtolower(Container::getMethodName($name))] ?? null;
			if ($type === null || $site === null || $type === $metadata->getClassName()) {
				continue;
			}

			if (!isset($names[strtolower($type)][$name])) {
				return $this->wiringNames[$file] = null;
			}
		}

		return $this->wiringNames[$file] = $names;
	}

	private function isA(string $object, string $className): bool
	{
		$object = strtolower($object);
		if ($object === strtolower($className)) {
			return true;
		}

		if (!isset($this->ancestors[$object])) {
			$this->ancestors[$object] = [];
			if ($this->reflectionProvider->hasClass($object)) {
				foreach ($this->reflectionProvider->getClass($object)->getParentClassesNames() as $parent) {
					$this->ancestors[$object][strtolower($parent)] = true;
				}
			}
		}

		return isset($this->ancestors[$object][strtolower($className)]);
	}

	// An object a callInjects() is given may be of the class: its classes and the class are related either way.
	private function related(string $object, string $className): bool
	{
		if ($this->isA($object, $className)) {
			return true;
		}

		if (!$this->reflectionProvider->hasClass($object)) {
			return true;
		}

		$type = $this->reflectionProvider->getClass($object);

		return $type->isInterface() || in_array(
			strtolower($object),
			$this->lowerAncestors($className),
			true,
		);
	}

	/**
	 * @return list<string>
	 */
	private function lowerAncestors(string $className): array
	{
		$names = [];
		if ($this->reflectionProvider->hasClass($className)) {
			$class = $this->reflectionProvider->getClass($className);
			foreach ([...$class->getParentClassesNames(), ...$class->getNativeReflection()->getInterfaceNames()] as $name) {
				$names[] = strtolower($name);
			}
		}

		return $names;
	}

}
