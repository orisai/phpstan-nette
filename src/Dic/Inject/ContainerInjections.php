<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\Inject;

use Nette\Application\IPresenter;
use Nette\DI\Container;
use OriPhpstan\Nette\Dic\Metadata\ContainerMetadata;
use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\SourceTreeDigest;
use PHPStan\Cache\Cache;
use PHPStan\Reflection\ReflectionProvider;
use Throwable;
use function array_keys;
use function file_get_contents;
use function get_class;
use function in_array;
use function is_array;
use function is_string;
use function sha1;
use function strpos;
use function strtolower;
use function substr;
use function version_compare;

/**
 * @phpstan-type Product array{string, string, string, array<string, true>}
 * @phpstan-type Index array{array<string, array<string, true>>, array<string, Site>, array<string, Site>, list<Product>}
 * @phpstan-import-type Site from InjectionSites
 */
// Which inject members the compiled containers set on objects of a class (docs/internals/dic.md#inject-members): the
// objects they create of the class or of a subclass — a service, an object a generated factory creates — and the
// members each gets. A subclass is read from the container's wiring where it lists every type of every service (the
// default `di › export › types: true`) and from reflection otherwise and for what a factory creates. A presenter is
// judged as any class (its service gets the inject tag nette/application adds unless the configuration overrides it);
// one no container creates is injected by the presenter factory on nette/application 3.1 and 3.2 and cannot be created
// on 3.3. Without a container loader, for a class a first-party callInjects() may reach, and where a container does not
// create the object itself, every member counts as injected.
// What every answer reads is read once per run, in the main process ahead of the workers (InjectionsMetaExtension): a
// forked worker inherits it, a spawned one reads the sites of each container from the cache, kept per container content.
final class ContainerInjections
{

	public const FORMAT_VERSION = 1;

	private const CACHE_KEY = 'orisai-nette-inject-sites-';

	private MultiContainerRegistry $registry;

	private CallInjectsIndex $calls;

	private ReflectionProvider $reflectionProvider;

	private Cache $cache;

	private OpenQuestions $questions;

	private ?string $identity;

	/** @var array<string, Index> */
	private array $index = [];

	/** @var array<string, array<string, true>> */
	private array $ancestors = [];

	/** @var array<string, InjectAnswer> */
	private array $answers = [];

	public function __construct(
		MultiContainerRegistry $registry,
		CallInjectsIndex $calls,
		ReflectionProvider $reflectionProvider,
		Cache $cache,
		OpenQuestions $questions,
		?string $codeVersion = null
	)
	{
		$this->registry = $registry;
		$this->calls = $calls;
		$this->reflectionProvider = $reflectionProvider;
		$this->cache = $cache;
		$this->questions = $questions;
		$this->identity = $codeVersion === null ? null : self::FORMAT_VERSION . '|' . $codeVersion;
	}

	public function isActive(): bool
	{
		return $this->registry->isActive();
	}

	public function prepare(): void
	{
		if (!$this->registry->isActive()) {
			return;
		}

		try {
			$this->calls->facts();
			foreach ($this->registry->getMetadataByProfile() as $metadata) {
				$this->indexOf($metadata);
			}
		} catch (Throwable $e) {
			// The answers report the failure (answerFor()).
		}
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
		foreach ($this->calls->facts() as [$file, , $classes]) {
			foreach ($classes as $object) {
				if ($object === CallInjectsIndex::ANY || $this->related($object, $className)) {
					return InjectAnswer::assumed(InjectAnswer::CALL_INJECTS . ' in ' . $file);
				}
			}
		}

		$sites = [];
		foreach ($this->registry->getMetadataByProfile() as $profile => $metadata) {
			[$wired, $wiredSites, $others, $products] = $this->indexOf($metadata);
			$candidates = [];
			foreach (array_keys($wired[strtolower($className)] ?? []) as $name) {
				$candidates[$name] = $wiredSites[$name];
			}

			foreach ($others as $name => $site) {
				if ($site[1] !== null && $this->isA($site[1], $className)) {
					$candidates[$name] = $site;
				}
			}

			foreach ($candidates as $name => $site) {
				if (isset($site[2][InjectionSites::ALL])) {
					return InjectAnswer::assumed('service ' . $name . ' (' . $profile . ')');
				}

				$sites[] = [$profile, "service '" . $name . "'", array_keys($site[2])];
			}

			foreach ($products as [$factory, $created, $productClass, $members]) {
				if (!$this->isA($productClass, $className)) {
					continue;
				}

				if (isset($members[InjectionSites::ALL])) {
					return InjectAnswer::assumed('factory ' . $factory . ' (' . $profile . ')');
				}

				$sites[] = [$profile, "factory '" . $factory . "' " . $created, array_keys($members)];
			}
		}

		if ($sites === [] && $class->is(IPresenter::class)) {
			return $this->unregisteredPresenter();
		}

		return InjectAnswer::ofSites($sites);
	}

	// A presenter no container creates: the presenter factory of nette/application 3.1 and 3.2 creates it and calls
	// callInjects() on it, 3.3 refuses to create it (PresenterFactoryCallback).
	private function unregisteredPresenter(): InjectAnswer
	{
		$version = NetteInstalledVersions::get()->getVersion('nette/application');
		if ($version !== null && version_compare($version, '3.3.0', '>=')) {
			return InjectAnswer::assumed('a presenter no container creates cannot be created (nette/application 3.3)');
		}

		return InjectAnswer::assumed('the presenter factory injects a presenter no container creates');
	}

	// Per container, read once: the services its wiring lists under each type (by lower-case type) with their sites, none
	// where the wiring does not list every service under its own type (a restricted `di › export › types`, which may
	// omit any type); the services whose created class the wiring does not stand for
	// (a `new` of a subclass of the declared type, every service where the wiring is not trusted), judged by reflection;
	// and what generated factories create.

	/**
	 * @return Index
	 */
	private function indexOf(ContainerMetadata $metadata): array
	{
		$file = $metadata->getFilePath();
		if (isset($this->index[$file])) {
			return $this->index[$file];
		}

		$code = @file_get_contents($file);
		[$services, $products] = is_string($code) ? $this->sitesOf($file, $code) : [[], []];
		$names = [];
		$sites = [];
		$others = [];
		$complete = true;
		foreach ($metadata->getServiceNames() as $name) {
			$method = strtolower(Container::getMethodName($name));
			$names[$method] = $name;
			$site = $services[$method] ?? null;
			if ($site === null || $site[1] === null) {
				continue;
			}

			$type = $metadata->getServiceTypeName($name);
			if ($type === $metadata->getClassName()) {
				continue;
			}

			if ($type !== null && strtolower($type) === strtolower($site[1])) {
				$sites[$name] = $site;
				if (!in_array($name, $metadata->getWiringBucket($type, 0), true)
					&& !in_array($name, $metadata->getWiringBucket($type, 1), true)
					&& !in_array($name, $metadata->getWiringBucket($type, 2), true)
				) {
					$complete = false;
				}
			} else {
				$others[$name] = $site;
			}
		}

		$wired = [];
		if ($complete) {
			foreach ($metadata->getWiring() as $type => $buckets) {
				foreach ($buckets as $bucket) {
					foreach ($bucket as $name) {
						if (isset($sites[$name])) {
							$wired[strtolower($type)][$name] = true;
						}
					}
				}
			}
		} else {
			$others += $sites;
			$sites = [];
		}

		$made = [];
		foreach ($products as [$label, $productClass, $members]) {
			if ($productClass === null) {
				continue;
			}

			$at = (int) strpos($label, '::');
			$method = substr($label, 0, $at);
			$made[] = [$names[strtolower($method)] ?? $method, substr(
				$label,
				$at + 2,
			), $productClass, $members];
		}

		return $this->index[$file] = [$wired, $sites, $others, $made];
	}

	/**
	 * @return array{array<string, Site>, list<Site>}
	 */
	private function sitesOf(string $file, string $code): array
	{
		$key = self::CACHE_KEY . sha1($file);
		$variableKey = $this->identity() . '|' . sha1($code);
		/** @var array{array<string, Site>, list<Site>}|null $stored */
		$stored = $this->cache->load($key, $variableKey);
		if (is_array($stored)) {
			return $stored;
		}

		$this->questions->computing('inject sites');
		$sites = InjectionSites::extract($code);
		$this->cache->save($key, $variableKey, $sites);

		return $sites;
	}

	private function identity(): string
	{
		return $this->identity ??= self::FORMAT_VERSION . '|' . sha1(SourceTreeDigest::of(['Dic/Inject' => __DIR__]));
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
