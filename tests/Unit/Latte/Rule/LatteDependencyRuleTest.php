<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\OutsideTemplateWritesValueExtension;
use OriPhpstan\Nette\Latte\Cache\LatteTemplateValueExtension;
use OriPhpstan\Nette\Latte\Cache\TemplateNeighbourhood;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Rule\LatteDependencyRule;
use PHPStan\Node\FileNode;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\TrackingScope;
use function strpos;

final class LatteDependencyRuleTest extends BaseTestCase
{

	private string $dir;

	protected function setUp(): void
	{
		$this->dir = TempDirectory::path('latte-dependency-rule');
		FileSystem::write($this->dir . '/a.latte', "{include 'b.latte'}\n");
		FileSystem::write($this->dir . '/b.latte', "{include 'c.latte'}\n");
		FileSystem::write($this->dir . '/c.latte', "content\n");
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
	}

	/**
	 * @group latte2
	 */
	public function testATemplateTracksItsNeighbourhoodTheGlobalsEveryIncluderAndEverySlice(): void
	{
		[$values, $files] = $this->track(true, $this->dir . '/c.latte');

		self::assertSame(
			[
				LatteTemplateValueExtension::HARVEST,
				LatteTemplateValueExtension::TEMPLATE_FACTORY,
				LatteTemplateValueExtension::neighbourhoodKey('c.latte'),
				LatteTemplateValueExtension::harvestHostKey('c.latte'),
				LatteTemplateValueExtension::orphanKey('c.latte'),
				OutsideTemplateWritesValueExtension::templateKey('c.latte'),
			],
			$values,
		);
		self::assertSame(
			[
				$this->dir . '/a.latte',
				$this->dir . '/b.latte',
				$this->store()->slicePath('c.latte'),
				$this->store()->slicePath('a.latte'),
				$this->store()->slicePath('b.latte'),
			],
			$files,
			'an includer\'s arguments reach every template below it, and the template\'s own include checks read its own slice',
		);
	}

	/**
	 * @group latte2
	 */
	public function testNarrowingOffTracksTheIncludersButNoSlice(): void
	{
		[$values, $files] = $this->track(false, $this->dir . '/c.latte');

		self::assertCount(6, $values);
		self::assertSame([$this->dir . '/a.latte', $this->dir . '/b.latte'], $files);
	}

	public function testAPhpFileTracksNothing(): void
	{
		self::assertSame([[], []], $this->track(true, $this->dir . '/Presenter.php'));
	}

	/**
	 * @return array{list<string>, list<string>}
	 */
	private function track(bool $narrowing, string $file): array
	{
		$universe = new LatteUniverse([$this->dir], $this->dir);
		$rule = new LatteDependencyRule(
			TestGuard::latte(true, $narrowing),
			$universe,
			new TemplateNeighbourhood(new TemplateEdgeIndex($universe, TestAdapter::accessor()), $universe),
			$this->store(),
		);

		$values = [];
		$files = [];
		$scope = $this->createMock(TrackingScope::class);
		$scope->method('getFile')->willReturn($file);
		$scope->method('trackValueDependency')->willReturnCallback(
			static function (string $extensionClass, string $key) use (&$values): void {
				self::assertSame(
					strpos($key, OutsideTemplateWritesValueExtension::templateKey('')) === 0
						? OutsideTemplateWritesValueExtension::class
						: LatteTemplateValueExtension::class,
					$extensionClass,
				);
				$values[] = $key;
			},
		);
		$scope->method('trackFileDependency')->willReturnCallback(
			static function (string $tracked) use (&$files): void {
				$files[] = $tracked;
			},
		);

		self::assertSame([], $rule->processNode(new FileNode([]), $scope));

		return [$values, $files];
	}

	private function store(): SiteScopeStore
	{
		return new SiteScopeStore($this->dir . '/store');
	}

}
