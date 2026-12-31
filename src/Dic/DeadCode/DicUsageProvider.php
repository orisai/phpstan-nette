<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\DeadCode;

use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;
use ShipMonk\PHPStan\DeadCode\Provider\VirtualUsageData;
use Throwable;
use function assert;
use function strtolower;

/**
 * The usages are read once per run, in the main process ahead of the workers: a forked worker inherits them, a spawned
 * one reads what the main process kept per container content.
 */
final class DicUsageProvider implements MemberUsageProvider
{

	private const Note = 'Called by compiled Nette DI container';

	private MultiContainerRegistry $registry;

	private ContainerUsages $containers;

	/** @var array<string, array<string, true>>|null */
	private ?array $usages = null;

	public function __construct(MultiContainerRegistry $registry, ContainerUsages $containers)
	{
		$this->registry = $registry;
		$this->containers = $containers;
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
	 * The usages of the class the container constructs, never of the class declaring the called method.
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
		$scope->trackValueDependency(DicUsageValueExtension::class, SentText::encode($className));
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
			foreach ($this->containers->of($file) as $class => $methods) {
				$usages[$class] = ($usages[$class] ?? []) + $methods;
			}
		}

		return $this->usages = $usages;
	}

}
