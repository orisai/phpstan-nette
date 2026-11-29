<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Support;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use OriPhpstan\Nette\Component\Adds\ComponentAddsValueExtension;
use OriPhpstan\Nette\Support\ComponentModelPackages;
use OriPhpstan\Nette\Tracing\Support\PackageType;
use OriPhpstan\Nette\Tracing\Support\ProjectInstalledVersions;
use OriPhpstan\Nette\Tracing\Support\TestCode;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\NoConfiguredCalls;
use function sys_get_temp_dir;
use function uniqid;

// Test code is the root package's autoload-dev paths unless testPaths names others, and its adds count
// in a library and not in a project unless component.adds.fromTests says (ruling of 2026-11-25); the per-file value a
// worker's facts depend on follows composer.json.
final class TestCodeTest extends BaseTestCase
{

	private const PACKAGE = 'orisai/phpstan-nette';

	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/component-adds-test-code-' . uniqid('', true);
		foreach (['src/App.php', 'tests/Unit/A.php', 'probes/B.php', 'fixtures/C.php', 'bootstrap.php', 'other/D.php'] as $file) {
			FileSystem::write($this->dir . '/' . $file, '<?php');
		}
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
		parent::tearDown();
	}

	public function testAutoloadDevPathsOfAProject(): void
	{
		$code = $this->testCode('project', null, null, [
			'psr-4' => ['Tests\\' => 'tests/', 'Probes\\' => ['probes']],
			'classmap' => ['fixtures'],
			'files' => ['bootstrap.php'],
		]);
		self::assertSame(
			[
				'src/App.php' => false,
				'tests/Unit/A.php' => true,
				'probes/B.php' => true,
				'fixtures/C.php' => true,
				'bootstrap.php' => true,
				'other/D.php' => false,
			],
			$this->excluded($code),
		);
	}

	public function testDefaultsAndOverrides(): void
	{
		$autoload = ['psr-4' => ['Tests\\' => 'tests/']];
		self::assertFalse(
			$this->testCode('library', null, null, $autoload)->isExcluded($this->dir . '/tests/Unit/A.php'),
		);
		self::assertFalse($this->testCode(null, null, null, $autoload)->isExcluded($this->dir . '/tests/Unit/A.php'));
		self::assertFalse(
			$this->testCode('project', true, null, $autoload)->isExcluded($this->dir . '/tests/Unit/A.php'),
		);
		self::assertTrue(
			$this->testCode('library', false, null, $autoload)->isExcluded($this->dir . '/tests/Unit/A.php'),
		);

		$configured = $this->testCode('project', null, [$this->dir . '/other'], $autoload);
		self::assertFalse($configured->isExcluded($this->dir . '/tests/Unit/A.php'));
		self::assertTrue($configured->isExcluded($this->dir . '/other/D.php'));
	}

	// A composer.json change of the type or of autoload-dev changes the value the file's facts depend on.
	public function testTheValueFollowsComposerJson(): void
	{
		$file = $this->dir . '/tests/Unit/A.php';
		$packages = ComponentModelPackages::fromInstalledJson($this->dir . '/none.json');
		$value = fn (TestCode $code): string => (new ComponentAddsValueExtension(
			$packages,
			$code,
			$this->dir,
			new NoConfiguredCalls(),
		))
			->getValue($file);

		$autoload = ['psr-4' => ['Tests\\' => 'tests/']];
		self::assertSame('test', $value($this->testCode('project', null, null, $autoload)));
		self::assertSame('', $value($this->testCode('library', null, null, $autoload)));
		self::assertSame('', $value($this->testCode('project', null, null, ['psr-4' => ['Tests\\' => 'probes/']])));
		self::assertSame(
			'tests/Unit/A.php',
			(new ComponentAddsValueExtension(
				$packages,
				$this->testCode('project', null, null, []),
				$this->dir,
				new NoConfiguredCalls(),
			))
				->keyToResultCache($file),
		);
	}

	/**
	 * @param array<string, mixed> $autoloadDev
	 * @param list<string>|null $testPaths
	 */
	private function testCode(?string $type, ?bool $fromTests, ?array $testPaths, array $autoloadDev): TestCode
	{
		FileSystem::write(
			$this->dir . '/composer.json',
			Json::encode(['name' => 'acme/app'] + ($autoloadDev === [] ? [] : ['autoload-dev' => $autoloadDev])),
		);
		$installed = ProjectInstalledVersions::fromRawData([
			[
				'root' => ['name' => 'acme/app', 'type' => $type, 'install_path' => $this->dir],
				'versions' => [self::PACKAGE => []],
			],
		], self::PACKAGE);

		return new TestCode($fromTests, $testPaths, new PackageType(null, $installed), $installed, $this->dir);
	}

	/**
	 * @return array<string, bool>
	 */
	private function excluded(TestCode $code): array
	{
		$excluded = [];
		foreach (['src/App.php', 'tests/Unit/A.php', 'probes/B.php', 'fixtures/C.php', 'bootstrap.php', 'other/D.php'] as $file) {
			$excluded[$file] = $code->isExcluded($this->dir . '/' . $file);
		}

		return $excluded;
	}

}
