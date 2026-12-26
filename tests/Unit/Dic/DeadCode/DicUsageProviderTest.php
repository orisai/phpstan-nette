<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\DeadCode;

use OriPhpstan\Nette\Dic\DeadCode\ContainerUsageExtractor;
use OriPhpstan\Nette\Dic\DeadCode\ContainerUsages;
use OriPhpstan\Nette\Dic\DeadCode\DicUsageProvider;
use OriPhpstan\Nette\Dic\DeadCode\DicUsageValueExtension;
use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use OriPhpstan\Trace\Support\OpenQuestions;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Cache\Cache;
use PHPStan\Cache\MemoryCacheStorage;
use PHPStan\Node\InClassNode;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TrackingScope;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\ChildService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\FooService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\ParentService;
use function count;
use function sort;

final class DicUsageProviderTest extends PHPStanTestCase
{

	use VersionGroupGate;

	/**
	 * Usages of members ParentService declares are emitted against the constructed ChildService; the dead-code detector
	 * resolves the ancestor hop out of collected class definitions.
	 */
	public function testUsagesAreEmittedAgainstTheConstructedClass(): void
	{
		self::assertSame(
			[
				ChildService::class . '::__construct',
				ChildService::class . '::configureParent',
			],
			$this->usagesFor(ChildService::class),
		);
	}

	public function testDeclaringAncestorEmitsNothingOfItsOwn(): void
	{
		self::assertSame([], $this->usagesFor(ParentService::class));
	}

	public function testClassTheContainerNeverConstructsEmitsNothing(): void
	{
		self::assertSame([], $this->usagesFor(FooService::class));
	}

	/**
	 * The answer is the container's alone, so the class's file depends on it as a value: a rebuild leaving the called
	 * methods as they were re-analyses nothing.
	 */
	public function testTheAnswerIsTrackedPerClassAndValuedByTheCalledMethods(): void
	{
		$provider = self::provider(__DIR__ . '/../Fixtures/fixture-container-loader.php');
		$scope = $this->createMock(TrackingScope::class);
		$scope->expects(self::once())->method('trackValueDependency')->with(
			DicUsageValueExtension::class,
			ChildService::class,
		);

		$provider->getUsages(
			new InClassNode( // @phpstan-ignore phpstanApi.constructor
				new Class_(ChildService::class),
				self::createReflectionProvider()->getClass(ChildService::class),
			),
			$scope,
		);

		$extension = new DicUsageValueExtension($provider);
		self::assertSame('__construct,configureparent', $extension->getValue(ChildService::class));
		self::assertSame('', $extension->getValue(ParentService::class));
	}

	public function testInactiveRegistryEmitsNothing(): void
	{
		self::assertSame([], $this->usagesFor(ChildService::class, null));
	}

	/**
	 * Kept per container content and code version: a provider of a later process reads what an earlier one extracted.
	 */
	public function testTheUsagesAreExtractedOncePerContainerContentAndCodeVersion(): void
	{
		$loader = __DIR__ . '/../Fixtures/fixture-container-loader.php';
		$cache = new Cache(new MemoryCacheStorage());
		$counts = [];
		foreach (['a', 'a', 'b', 'b'] as $codeVersion) {
			$questions = new OpenQuestions();
			$provider = new DicUsageProvider(
				new MultiContainerRegistry($loader),
				new ContainerUsages(new ContainerUsageExtractor(), $cache, $questions, $codeVersion),
			);
			$provider->prepare();
			self::assertSame(
				['__construct' => true, 'configureparent' => true],
				$provider->calledMethodNames(ChildService::class),
			);
			$counts[] = $questions->computations()['dic usages'] ?? 0;
		}

		$files = count((new MultiContainerRegistry($loader))->getContainerFilePaths());
		self::assertGreaterThan(1, $files);
		self::assertSame([$files, 0, $files, 0], $counts);
	}

	public function testPreparingWithoutALoaderReadsNothing(): void
	{
		$questions = new OpenQuestions();
		(new DicUsageProvider(
			new MultiContainerRegistry(null),
			new ContainerUsages(new ContainerUsageExtractor(), new Cache(new MemoryCacheStorage()), $questions),
		))->prepare();

		self::assertSame([], $questions->computations());
	}

	public function testAFailingLoaderIsLeftToTheAnalysisAskingForTheUsages(): void
	{
		$provider = self::provider(__DIR__ . '/missing-loader.php');
		$provider->prepare();

		self::assertSame(
			'unavailable:LogicException',
			(new DicUsageValueExtension($provider))->getValue(ChildService::class),
		);
	}

	private static function provider(?string $loaderFile): DicUsageProvider
	{
		return new DicUsageProvider(
			new MultiContainerRegistry($loaderFile),
			new ContainerUsages(
				new ContainerUsageExtractor(),
				new Cache(new MemoryCacheStorage()),
				new OpenQuestions(),
			),
		);
	}

	/**
	 * @return list<string>
	 */
	private function usagesFor(
		string $className,
		?string $loaderFile = __DIR__ . '/../Fixtures/fixture-container-loader.php'
	): array
	{
		$provider = self::provider($loaderFile);

		// Built by hand so the provider's real entry point is exercised without a collector round-trip
		$node = new InClassNode( // @phpstan-ignore phpstanApi.constructor
			new Class_($className),
			self::createReflectionProvider()->getClass($className),
		);

		$described = [];

		foreach ($provider->getUsages($node, $this->createMock(TrackingScope::class)) as $usage) {
			$described[] = $usage->getMemberRef()->toHumanString();
		}

		sort($described);

		return $described;
	}

}
