<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Callers;

use Nette\Application\UI\Component as UiComponent;
use OriPhpstan\Nette\NetteTracing\Lifecycle;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Support\TestCode;
use OriPhpstan\Trace\VendorBoundary;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use ReflectionClass;
use ReflectionMethod;
use function array_merge;
use function array_shift;
use function array_unique;
use function array_values;
use function explode;
use function preg_match;
use function sort;
use function strncmp;
use function strpos;
use function strtolower;
use function substr;
use const PHP_VERSION_ID;

/**
 * The calls that may enter a method, counted as shipmonk/dead-code-detector counts them.
 *
 * @phpstan-import-type Receivers from MethodCallIndex
 */
final class PossibleCallers
{

	public const REFLECTED_METHODS = 'getmethods';

	private MethodCallIndex $index;

	private ReflectionProvider $reflectionProvider;

	private ?Finality $finality;

	private VendorBoundary $boundary;

	private ?TestCode $testCode;

	/** @var array<string, array{bool, list<string>, list<array{string, string}>}> */
	private array $bodies = [];

	public function __construct(
		MethodCallIndex $index,
		ReflectionProvider $reflectionProvider,
		?Finality $finality,
		VendorBoundary $boundary,
		?TestCode $testCode
	)
	{
		$this->index = $index;
		$this->reflectionProvider = $reflectionProvider;
		$this->finality = $finality;
		$this->boundary = $boundary;
		$this->testCode = $testCode;
	}

	public function isClosedProject(): bool
	{
		return $this->finality !== null && $this->finality->isClosedProject();
	}

	/**
	 * @param list<string> $files the first-party files the answer reads, appended
	 * @param list<array{string, string}> $dependencies the value dependencies, appended
	 * @return list<string>|null the sites of the calls that may enter the method from a body that may run; null for a call
	 *                           the index cannot attribute
	 */
	public function sitesOf(ReflectionMethod $method, array &$files, array &$dependencies): ?array
	{
		$sites = $this->directSites($method, $files, $dependencies);
		if ($sites === null) {
			return null;
		}

		$live = [];
		foreach ($sites as $site) {
			[$mayRun, $bodyFiles, $bodyDependencies] = $this->bodyMayRun(self::bodyOf($site));
			$files = array_merge($files, $bodyFiles);
			$dependencies = array_merge($dependencies, $bodyDependencies);
			if ($mayRun) {
				$live[] = $site;
			}
		}

		return $live;
	}

	/**
	 * Whether only the written calls may reach the method, not the framework, a test runner, vendor code or the users of
	 * an `@api`.
	 *
	 * @param list<string> $files the first-party files the answer reads, appended
	 */
	public function isCalledOnlyAsWritten(ReflectionMethod $method, ClassReflection $class, array &$files): bool
	{
		$name = $method->getName();
		$declaring = $method->getDeclaringClass();
		$file = $declaring->getFileName();
		if (
			strncmp($name, '__', 2) === 0
			|| $this->isApi($name, $this->reflectionProvider->getClass($declaring->getName()), $files)
			|| ($file !== false && $this->testCode !== null && $this->testCode->isTest($file))
			|| (
				preg_match('~^(?:get|is|set)[A-Z0-9_]~', $name) === 1
				&& ($declaring->hasMethod('__get') || $declaring->hasMethod('__set'))
			)
			|| (PHP_VERSION_ID >= 80000 && $method->getAttributes() !== [])
			|| (
				$class->is(UiComponent::class)
				&& (
					Lifecycle::presenterPhaseOf($name) !== Lifecycle::PHASE_EXTERNAL
					|| strtolower($name) === 'render'
					|| preg_match('~^createComponent[A-Z0-9]~', $name) === 1
				)
			)
		) {
			return false;
		}

		foreach ([...self::ancestors($declaring), ...array_values($declaring->getInterfaces())] as $ancestor) {
			$ancestorFile = $ancestor->getFileName();
			if (
				$ancestor->hasMethod($name)
				&& ($ancestorFile === false || !$this->boundary->isFirstParty($ancestorFile))
			) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether the method or the class declaring it is `@api`, or an ancestor or interface declaring the method itself is
	 * or declares it so, inside the first-party paths, as shipmonk/dead-code-detector reads `@api`.
	 *
	 * @param list<string> $files
	 */
	private function isApi(string $name, ClassReflection $declaring, array &$files): bool
	{
		$candidates = [$declaring, ...array_values($declaring->getInterfaces()), ...$declaring->getParents()];
		foreach ($candidates as $candidate) {
			$file = $candidate->getFileName();
			$native = $candidate->getNativeReflection();
			$declarer = $native->hasMethod($name) ? $native->getMethod($name)->getDeclaringClass()->getName() : null;
			if (
				$file === null
				|| !$this->boundary->isFirstParty($file)
				|| $declarer === null
				|| strtolower($declarer) !== strtolower($candidate->getName())
			) {
				continue;
			}

			$files[] = $file;
			if (
				self::mentionsApi($native->getDocComment())
				|| self::mentionsApi($native->getMethod($name)->getDocComment())
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string|false $docComment
	 */
	private static function mentionsApi($docComment): bool
	{
		return $docComment !== false && strpos($docComment, '@api') !== false;
	}

	/**
	 * @return array{bool, list<string>, list<array{string, string}>} whether a way in reaches the body, the files and
	 *                                                                 the dependencies read
	 */
	private function bodyMayRun(string $body): array
	{
		if (isset($this->bodies[$body])) {
			return $this->bodies[$body];
		}

		$files = [];
		$dependencies = [];
		$queue = [$body];
		$seen = [$body => true];
		while ($queue !== []) {
			$method = $this->entryOf(array_shift($queue), $files);
			if ($method === null) {
				return $this->bodies[$body] = [true, $files, $dependencies];
			}

			$sites = $this->directSites($method, $files, $dependencies);
			if ($sites === null) {
				return $this->bodies[$body] = [true, $files, $dependencies];
			}

			foreach ($sites as $site) {
				$caller = self::bodyOf($site);
				if (!isset($seen[$caller])) {
					$seen[$caller] = true;
					$queue[] = $caller;
				}
			}
		}

		return $this->bodies[$body] = [false, $files, $dependencies];
	}

	/**
	 * The method of a body that runs only where a call enters it, null for a way in.
	 *
	 * @param list<string> $files
	 */
	private function entryOf(string $body, array &$files): ?ReflectionMethod
	{
		if (strpos($body, '::') === false) {
			return null;
		}

		[$className, $name] = explode('::', $body, 2);
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($className);
		$native = $class->getNativeReflection();
		if (!$class->isClass() || !$native->hasMethod($name)) {
			return null;
		}

		$method = $native->getMethod($name);
		if (
			strtolower($method->getDeclaringClass()->getName()) !== strtolower($class->getName())
			|| !$this->isCalledOnlyAsWritten($method, $class, $files)
			|| (!$method->isPrivate() && !$this->isClosedProject())
		) {
			return null;
		}

		return $method;
	}

	/**
	 * @param list<string> $files
	 * @param list<array{string, string}> $dependencies
	 * @return list<string>|null
	 */
	private function directSites(ReflectionMethod $method, array &$files, array &$dependencies): ?array
	{
		$name = $method->getName();
		if ($this->index->isNamed($name) || $this->index->callsAny()) {
			return null;
		}

		$dependencies[] = [MethodCallsValueExtension::class, strtolower($name)];
		$declaring = $this->reflectionProvider->getClass($method->getDeclaringClass()->getName());
		$reflection = $this->reflectionProvider->getClass(ReflectionClass::class);
		foreach ($this->index->callsOf(self::REFLECTED_METHODS, $files) as [, $receivers]) {
			if ($this->mayReceive($receivers, $reflection, 'getMethods', $files, $dependencies)) {
				return null;
			}
		}

		foreach ($this->index->callsOf(MethodCallIndex::DYNAMIC, $files) as [, $receivers]) {
			if ($this->mayReceive($receivers, $declaring, null, $files, $dependencies)) {
				return null;
			}
		}

		$sites = [];
		foreach ($this->index->callsOf($name, $files) as [$site, $receivers]) {
			if (!$this->mayReceive($receivers, $declaring, $name, $files, $dependencies)) {
				continue;
			}

			if ($site === null) {
				return null;
			}

			$sites[] = $site;
		}

		$sites = array_values(array_unique($sites));
		sort($sites);

		return $sites;
	}

	/**
	 * Whether a call on the receivers may run the declaring class's method of the name (any method for null).
	 *
	 * @param Receivers $receivers
	 * @param list<string> $files
	 * @param list<array{string, string}> $dependencies
	 */
	private function mayReceive(
		?array $receivers,
		ClassReflection $declaring,
		?string $name,
		array &$files,
		array &$dependencies
	): bool
	{
		if ($receivers === null) {
			return true;
		}

		foreach ($receivers as [$className, $exact]) {
			if (!$this->reflectionProvider->hasClass($className)) {
				return true;
			}

			$receiver = $this->reflectionProvider->getClass($className);
			$this->read($receiver, $files);
			if ($receiver->getName() === $declaring->getName() || $receiver->isSubclassOfClass($declaring)) {
				$native = $receiver->getNativeReflection();
				if (
					$name === null
					|| (
						$native->hasMethod($name)
						&& $native->getMethod($name)->getDeclaringClass()->getName() === $declaring->getName()
					)
				) {
					return true;
				}

				continue;
			}

			if ($declaring->isSubclassOfClass($receiver)) {
				if (!$exact) {
					return true;
				}

				continue;
			}

			if (!$exact && !$receiver->isClass() && !$this->isFinal($declaring, $dependencies)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether no subclass of the class may implement another interface.
	 *
	 * @param list<array{string, string}> $dependencies
	 */
	private function isFinal(ClassReflection $class, array &$dependencies): bool
	{
		if ($this->finality === null) {
			return $class->isFinalByKeyword();
		}

		$dependency = $this->finality->dependency($class, null);
		if ($dependency !== null) {
			$dependencies[] = $dependency;
		}

		return $this->finality->ofClass($class)->isFinal();
	}

	/**
	 * @param list<string> $files
	 */
	private function read(ClassReflection $class, array &$files): void
	{
		foreach ([$class, ...$class->getParents(), ...array_values($class->getInterfaces())] as $declaration) {
			$file = $declaration->getFileName();
			if ($file !== null && $this->boundary->isFirstParty($file)) {
				$files[] = $file;
			}
		}
	}

	private static function bodyOf(string $site): string
	{
		$hash = strpos($site, '#');

		return $hash === false ? $site : substr($site, 0, $hash);
	}

	/**
	 * @param ReflectionClass<object> $class
	 * @return list<ReflectionClass<object>>
	 */
	private static function ancestors(ReflectionClass $class): array
	{
		$ancestors = [];
		$parent = $class->getParentClass();
		while ($parent !== false) {
			$ancestors[] = $parent;
			$parent = $parent->getParentClass();
		}

		return $ancestors;
	}

}
