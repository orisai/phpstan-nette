<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\DeadCode;

use LogicException;
use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\DI\Extensions\DIExtension;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Dic\DeadCode\ContainerUsageExtractor;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\AlphaOnlyService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\AlphaVariant;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\BarService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\ChildService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\DuplicateService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\FooService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\ImportedService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\NotAutowiredService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\NumericNameService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\ParentService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\SetupService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\StaticConfigurator;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\TaggedService;
use Tests\OriPhpstan\Nette\Unit\Dic\Fixtures\App\Widget;
use function tempnam;

final class ContainerUsageExtractorTest extends BaseTestCase
{

	public function testExtractsUsagesFromFixtureContainer(): void
	{
		$usages = (new ContainerUsageExtractor())->extractFromFile($this->alphaContainerFile());

		self::assertArrayHasKey('__construct', $usages[FooService::class]);
		self::assertArrayHasKey('__construct', $usages[BarService::class]);
		self::assertArrayHasKey('__construct', $usages[NumericNameService::class]);
		self::assertArrayHasKey('__construct', $usages[TaggedService::class]);
		self::assertArrayHasKey('__construct', $usages[DuplicateService::class]);
		self::assertArrayHasKey('__construct', $usages[NotAutowiredService::class]);
		self::assertArrayHasKey('__construct', $usages[SetupService::class]);
		self::assertArrayHasKey('__construct', $usages[AlphaVariant::class]);
		self::assertArrayHasKey('__construct', $usages[AlphaOnlyService::class]);
		self::assertArrayHasKey('__construct', $usages[Widget::class]);

		self::assertArrayHasKey('setdependency', $usages[SetupService::class]);
		self::assertArrayHasKey('configure', $usages[StaticConfigurator::class]);

		self::assertArrayHasKey('__construct', $usages[ChildService::class]);
		self::assertArrayHasKey('configureparent', $usages[ChildService::class]);
		self::assertArrayNotHasKey(ParentService::class, $usages);

		self::assertArrayNotHasKey(ImportedService::class, $usages);
		self::assertArrayNotHasKey(Container::class, $usages);
	}

	/**
	 * nette/di 3.2.4+ on PHP 8.4 builds a lazy service as a ghost whose initializer constructs and sets it up.
	 *
	 * @requires PHP >= 8.4
	 */
	public function testALazyServiceIsConstructedAndSetUpInItsGhostInitializer(): void
	{
		InstalledVersionsGuard::requireNetteLine('nette/di', '>=3.2.4');
		$compiler = new Compiler();
		$compiler->addExtension('di', new DIExtension());
		$compiler->addConfig([
			'di' => ['lazy' => true],
			'services' => [
				'foo' => FooService::class,
				'setup' => ['factory' => SetupService::class, 'setup' => ['setDependency']],
				'bar' => BarService::class,
			],
		]);
		$code = '<?php ' . $compiler->setClassName('LazyGhostContainer')->compile();
		self::assertStringContainsString('newLazyGhost', $code);

		[$base, $file] = $this->writeTempContainerFile($code);
		try {
			$usages = (new ContainerUsageExtractor())->extractFromFile($file);
		} finally {
			$this->deleteTempContainerFile($base, $file);
		}

		self::assertArrayHasKey('setdependency', $usages[SetupService::class] ?? []);
		self::assertArrayHasKey('__construct', $usages[BarService::class] ?? []);
	}

	public function testUnparseableFileThrows(): void
	{
		[$base, $file] = $this->writeTempContainerFile('<?php class {');
		$this->expectException(LogicException::class);

		try {
			(new ContainerUsageExtractor())->extractFromFile($file);
		} finally {
			$this->deleteTempContainerFile($base, $file);
		}
	}

	public function testUnreadableFileThrows(): void
	{
		$this->expectException(LogicException::class);
		(new ContainerUsageExtractor())->extractFromFile('/nonexistent/path/to/container.php');
	}

	public function testAnonymousClassMidMethodDoesNotWipeOuterScope(): void
	{
		$code = <<<'PHP'
<?php
class ScopeStackContainer
{
	public function createServiceFoo()
	{
		$service = new Foo();
		$x = new class {
			public function m()
			{
			}
		};
		$service->setBar();
	}
}
PHP;

		[$base, $file] = $this->writeTempContainerFile($code);

		try {
			$usages = (new ContainerUsageExtractor())->extractFromFile($file);
		} finally {
			$this->deleteTempContainerFile($base, $file);
		}

		self::assertArrayHasKey('setbar', $usages['Foo']);
	}

	public function testClosureParamShadowsOuterBindingWithoutLeaking(): void
	{
		$code = <<<'PHP'
<?php
class ClosureShadowContainer
{
	public function createServiceFoo()
	{
		$service = new Foo();
		array_map(function ($service) {
			$service->other();
		}, []);
		$service->setBar();
	}
}
PHP;

		[$base, $file] = $this->writeTempContainerFile($code);

		try {
			$usages = (new ContainerUsageExtractor())->extractFromFile($file);
		} finally {
			$this->deleteTempContainerFile($base, $file);
		}

		self::assertArrayHasKey('setbar', $usages['Foo']);
		self::assertArrayNotHasKey('other', $usages['Foo']);
	}

	public function testClosureUseCapturesOuterBinding(): void
	{
		$code = <<<'PHP'
<?php
class ClosureUseContainer
{
	public function createServiceFoo()
	{
		$service = new Foo();
		$fn = function () use ($service) {
			$service->viaUse();
		};
	}
}
PHP;

		[$base, $file] = $this->writeTempContainerFile($code);

		try {
			$usages = (new ContainerUsageExtractor())->extractFromFile($file);
		} finally {
			$this->deleteTempContainerFile($base, $file);
		}

		self::assertArrayHasKey('viause', $usages['Foo']);
	}

	/**
	 * A service created by a method of another service (`factory: @maker::make()`) calls that method on the type the
	 * container declares for the other service, wherever its factory method stands in the file.
	 */
	public function testAMethodCalledOnAnotherServiceIsUsedOnThatServicesType(): void
	{
		$code = <<<'PHP'
<?php
class ServiceMethodContainer extends Nette\DI\Container
{
	public function createServiceMade(): Made
	{
		$service = $this->getService('maker')->make();
		$this->getService('a.b')->setUp();
		$this->getService('01')->numbered();
		$this->getService('missing')->unknown();
		$this->getService($name)->dynamic();
		$this->other->getService('maker')->foreign();
		$this->getService('untyped')->untyped();
		return $service;
	}

	public function createServiceMaker(): Maker
	{
		return new Maker;
	}

	public function createServiceA__b(): \Dotted\Maker
	{
		return new \Dotted\Maker;
	}

	public function createService01(): Numbered
	{
		return new Numbered;
	}

	public function createServiceUntyped()
	{
		return new Untyped;
	}
}
PHP;

		$usages = (new ContainerUsageExtractor())->extract($code, 'ServiceMethodContainer.php');

		self::assertSame(['__construct' => true, 'make' => true], $usages['Maker']);
		self::assertSame(['__construct' => true, 'setup' => true], $usages['Dotted\Maker']);
		self::assertSame(['__construct' => true, 'numbered' => true], $usages['Numbered']);
		self::assertSame(['__construct' => true], $usages['Untyped']);
		self::assertArrayNotHasKey('Made', $usages);
	}

	private function alphaContainerFile(): string
	{
		/** @var array<string, Container> $containers */
		$containers = require __DIR__ . '/../Fixtures/fixture-container-loader.php';

		$file = (new ReflectionClass($containers['alpha']))->getFileName();

		if ($file === false) {
			throw new LogicException('Fixture container "alpha" has no file.');
		}

		return $file;
	}

	/**
	 * @return array{0: string, 1: string}
	 */
	private function writeTempContainerFile(string $code): array
	{
		$dir = __DIR__ . '/../../../../var/tools/PHPUnit.DicFixtures';
		FileSystem::createDir($dir);

		$base = tempnam($dir, 'dic');

		if ($base === false) {
			throw new LogicException('Cannot create temp container fixture file.');
		}

		$file = $base . '.php';
		FileSystem::write($file, $code);

		return [$base, $file];
	}

	private function deleteTempContainerFile(string $base, string $file): void
	{
		FileSystem::delete($file);
		FileSystem::delete($base);
	}

}
