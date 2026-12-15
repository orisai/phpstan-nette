<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use OriPhpstan\Nette\Component\Adds\ComponentAddsValueExtension;
use OriPhpstan\Nette\Support\ComponentModelPackages;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use OriPhpstan\Trace\Support\PackageType;
use OriPhpstan\Trace\Support\ProjectInstalledVersions;
use OriPhpstan\Trace\Support\TestCode;
use PHPUnit\Framework\Assert;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Doubles\Component\Adds\Packages\FixturePackages;
use Tests\OriPhpstan\Nette\Doubles\Component\Adds\Packages\Related\RelatedStore;
use Tests\OriPhpstan\Nette\Doubles\Component\Adds\Packages\Unrelated\UnrelatedStore;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\NoConfiguredCalls;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function array_map;

/**
 * Which installed packages relate to nette/component-model, through require, require-dev or conflict, transitively; a
 * file maps to its package by the installed paths.
 */
final class ComponentModelPackagesTest extends BaseTestCase
{

	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = TempDirectory::path('component-model-packages');
		FileSystem::createDir($this->dir . '/composer');
		FileSystem::createDir($this->dir . '/acme/sheet');
		FileSystem::write($this->dir . '/acme/sheet/Sheet.php', '<?php');
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
		parent::tearDown();
	}

	public function testFixtureTree(): void
	{
		$packages = FixturePackages::create();
		self::assertFalse($packages->relates('acme/unrelated'));
		self::assertTrue($packages->relates('acme/related'), 'through acme/grid, which a monorepo replaces');
		self::assertTrue($packages->relates('nette/application'));
		self::assertTrue($packages->relates('nette/component-model'));
		self::assertFalse($packages->relates('nette/utils'));
		self::assertFalse($packages->relates('acme/not-installed'));

		$unrelated = (string) (new ReflectionClass(UnrelatedStore::class))->getFileName();
		$related = (string) (new ReflectionClass(RelatedStore::class))->getFileName();
		self::assertSame('acme/unrelated', $packages->packageOf($unrelated));
		self::assertFalse($packages->mayAdd($unrelated));
		self::assertTrue($packages->mayAdd($related));
		self::assertNull($packages->packageOf(__FILE__));
		self::assertTrue($packages->mayAdd(__FILE__), 'code of no package keeps the rules');
	}

	public function testRelations(): void
	{
		$packages = $this->installed([
			'a/require-dev' => ['require-dev' => ['nette/component-model' => '^3.0']],
			'a/conflict' => ['conflict' => ['nette/component-model' => '<3.0']],
			'a/dev-of-dev' => ['require-dev' => ['a/require' => '^1.0']],
			'a/require' => ['require' => ['nette/component-model' => '^3.0']],
			'a/transitive' => ['require' => ['a/require' => '^1.0']],
			'a/provider' => ['provide' => ['a/virtual' => '1.0'], 'require' => ['a/transitive' => '^1.0']],
			'a/virtual-user' => ['require' => ['a/virtual' => '^1.0']],
			'a/cycle-one' => ['require' => ['a/cycle-two' => '^1.0']],
			'a/cycle-two' => ['require' => ['a/cycle-one' => '^1.0']],
			'a/replaces-model' => ['replace' => ['nette/component-model' => 'self.version']],
			'a/model-user' => ['require' => ['nette/component-model' => '^3.0']],
		]);
		self::assertSame(
			[
				'a/require-dev' => true,
				'a/conflict' => true,
				'a/dev-of-dev' => false,
				'a/require' => true,
				'a/transitive' => true,
				'a/provider' => true,
				'a/virtual-user' => true,
				'a/cycle-one' => false,
				'a/cycle-two' => false,
				'a/replaces-model' => true,
				'a/model-user' => true,
			],
			array_map(
				static fn (string $name): bool => $packages->relates($name),
				[
					'a/require-dev' => 'a/require-dev',
					'a/conflict' => 'a/conflict',
					'a/dev-of-dev' => 'a/dev-of-dev',
					'a/require' => 'a/require',
					'a/transitive' => 'a/transitive',
					'a/provider' => 'a/provider',
					'a/virtual-user' => 'a/virtual-user',
					'a/cycle-one' => 'a/cycle-one',
					'a/cycle-two' => 'a/cycle-two',
					'a/replaces-model' => 'a/replaces-model',
					'a/model-user' => 'a/model-user',
				],
			),
		);
	}

	public function testAnEntryWithoutAPackageNameIsSkipped(): void
	{
		FileSystem::write($this->dir . '/composer/installed.json', Json::encode(['packages' => [
			'a/not-an-entry',
			['version' => '1.0.0', 'require' => ['nette/component-model' => '^3.0']],
			['name' => 'a/require', 'require' => ['nette/component-model' => '^3.0']],
		]]));
		$packages = ComponentModelPackages::fromInstalledJson($this->dir . '/composer/installed.json');

		self::assertTrue($packages->relates('a/require'));
		self::assertFalse($packages->relates('a/not-an-entry'));
	}

	/** A composer update that changes the relation changes the value the workers' facts depend on. */
	public function testAnUpdateChangingTheRelationInvalidates(): void
	{
		$before = $this->installed(['acme/sheet' => ['require' => ['nette/utils' => '^4.0']]]);
		$value = self::values($before)->getValue(ComponentAddsValueExtension::PACKAGES);
		self::assertFalse($before->mayAdd($this->dir . '/acme/sheet/Sheet.php'));

		$same = $this->installed(['acme/sheet' => ['require' => ['nette/utils' => '^4.1']]]);
		self::assertSame(
			$value,
			self::values($same)->getValue(ComponentAddsValueExtension::PACKAGES),
		);

		$after = $this->installed(['acme/sheet' => ['require' => ['nette/application' => '^3.2']]] + [
			'nette/application' => ['require' => ['nette/component-model' => '^3.0']],
		]);
		self::assertTrue($after->mayAdd($this->dir . '/acme/sheet/Sheet.php'));
		self::assertNotSame(
			$value,
			self::values($after)->getValue(ComponentAddsValueExtension::PACKAGES),
		);
	}

	/** The real metadata of the installed vendor, as an analysed project's is read. */
	public function testInstalledVendor(): void
	{
		$packages = ComponentModelPackages::fromProject();
		foreach (['nette/application', 'nette/forms', 'nette/component-model'] as $name) {
			self::assertTrue($packages->relates($name), $name);
		}

		foreach (['nette/utils', 'nette/di', 'nette/http', 'latte/latte', 'phpunit/phpunit', 'nikic/php-parser'] as $name) {
			self::assertFalse($packages->relates($name), $name);
		}

		$file = (string) (new ReflectionClass(Assert::class))->getFileName();
		self::assertSame('phpunit/phpunit', $packages->packageOf($file));
	}

	private static function values(ComponentModelPackages $packages): ComponentAddsValueExtension
	{
		$installed = ProjectInstalledVersions::fromRawData([], NetteInstalledVersions::PACKAGE);

		return new ComponentAddsValueExtension(
			$packages,
			new TestCode(true, null, new PackageType('open'), $installed, '/'),
			'/',
			new NoConfiguredCalls(),
		);
	}

	/**
	 * @param array<string, array<string, array<string, string>>> $packages
	 */
	private function installed(array $packages): ComponentModelPackages
	{
		$list = [];
		foreach ($packages as $name => $sections) {
			$list[] = ['name' => $name, 'install-path' => '../' . $name] + $sections;
		}

		FileSystem::write($this->dir . '/composer/installed.json', Json::encode(['packages' => $list]));

		return ComponentModelPackages::fromInstalledJson($this->dir . '/composer/installed.json');
	}

}
