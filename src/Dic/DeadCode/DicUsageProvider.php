<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\DeadCode;

use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\SourceTreeDigest;
use PhpParser\Node;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Cache\Cache;
use PHPStan\Node\InClassNode;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;
use Throwable;
use function assert;
use function is_array;
use function sha1;
use function strtolower;
use const PHP_VERSION_ID;

// The usages are read once per run, in the main process ahead of the workers (DicUsageMetaExtension): a forked worker
// inherits them, a spawned one reads what the main process kept per container content.
final class DicUsageProvider implements MemberUsageProvider
{

	public const FORMAT_VERSION = 1;

	private const Note = 'Called by compiled Nette DI container';

	private const CACHE_KEY = 'orisai-nette-dic-usages-';

	private MultiContainerRegistry $registry;

	private ContainerUsageExtractor $extractor;

	private Cache $cache;

	private OpenQuestions $questions;

	private ?string $identity;

	/** @var array<string, array<string, true>>|null */
	private ?array $usages = null;

	public function __construct(
		MultiContainerRegistry $registry,
		ContainerUsageExtractor $extractor,
		Cache $cache,
		OpenQuestions $questions,
		?string $codeVersion = null
	)
	{
		$this->registry = $registry;
		$this->extractor = $extractor;
		$this->cache = $cache;
		$this->questions = $questions;
		$this->identity = $codeVersion === null ? null : self::identityOf($codeVersion);
	}

	public function prepare(): void
	{
		if (!$this->registry->isActive()) {
			return;
		}

		try {
			$this->resolveUsages();
		} catch (Throwable $e) {
			// The analysis asking for the usages reports the loader failure.
		}
	}

	/**
	 * The usage is emitted against the class the container CONSTRUCTS, never against the class that
	 * declares the called method: `new Helper` reaches `HelperBase::__construct` through a hierarchy
	 * edge that lives in a third file, and nothing salts it - the compiled $wiring carries the
	 * ancestors of registered SERVICES only, so a class the container merely constructs can change its
	 * `extends` clause without moving one container byte. Resolving the hop here would mean caching
	 * HelperBase.php's verdict against Helper.php's contents, which PHPStan requeues in the opposite
	 * direction. Emitted this way, the hop is resolved by the dead-code detector's own aggregate stage
	 * from collected class definitions, and the only cross-file read left - the analysed class's own
	 * inherited members - runs along the descendant-to-ancestor edge PHPStan already tracks.
	 *
	 * @return list<ClassMethodUsage>
	 */
	public function getUsages(Node $node, Scope $scope): array
	{
		if (!$node instanceof InClassNode) { // @phpstan-ignore phpstanApi.instanceofAssumption
			return [];
		}

		if (!$this->registry->isActive()) {
			return [];
		}

		$classReflection = $node->getClassReflection();
		$className = $classReflection->getName();
		// shipmonk's collector passes its own analysis scope through under the plain Scope type.
		assert($scope instanceof DependencyTracker);
		$scope->trackValueDependency(DicUsageValueExtension::class, $className);
		$calledMethodNames = $this->calledMethodNames($className);

		if ($calledMethodNames === []) {
			return [];
		}

		$usages = [];

		foreach ($classReflection->getNativeReflection()->getMethods() as $method) {
			if (!isset($calledMethodNames[strtolower($method->getName())])) {
				continue;
			}

			$usages[] = new ClassMethodUsage(
				UsageOrigin::createVirtual($this, VirtualUsageData::withNote(self::Note)),
				new ClassMethodRef($className, $method->getName(), false),
			);
		}

		return $usages;
	}

	/**
	 * @return array<string, true>
	 */
	public function calledMethodNames(string $className): array
	{
		return $this->resolveUsages()[$className] ?? [];
	}

	/**
	 * @return array<string, array<string, true>>
	 */
	private function resolveUsages(): array
	{
		if ($this->usages !== null) {
			return $this->usages;
		}

		$usages = [];

		foreach ($this->registry->getContainerFilePaths() as $file) {
			foreach ($this->usagesOf($file) as $class => $methods) {
				$usages[$class] = ($usages[$class] ?? []) + $methods;
			}
		}

		return $this->usages = $usages;
	}

	/**
	 * @return array<string, array<string, true>>
	 */
	private function usagesOf(string $file): array
	{
		$code = $this->extractor->read($file);
		$key = self::CACHE_KEY . sha1($file);
		$variableKey = $this->identity() . '|' . sha1($code);
		/** @var array<string, array<string, true>>|null $stored */
		$stored = $this->cache->load($key, $variableKey);
		if (is_array($stored)) {
			return $stored;
		}

		$this->questions->computing('dic usages');
		$usages = $this->extractor->extract($code, $file);
		$this->cache->save($key, $variableKey, $usages);

		return $usages;
	}

	private function identity(): string
	{
		return $this->identity ??= self::identityOf(sha1(SourceTreeDigest::of(['Dic/DeadCode' => __DIR__])));
	}

	// The extraction parses with the host's PHP version and the installed parser.
	private static function identityOf(string $codeVersion): string
	{
		$installed = NetteInstalledVersions::get();
		$phpstan = $installed->getVersion('phpstan/phpstan') ?? '';
		$parser = $installed->getVersion('nikic/php-parser') ?? '';

		return self::FORMAT_VERSION . '|' . $codeVersion . '|' . PHP_VERSION_ID . '|' . $phpstan . '|' . $parser;
	}

}
