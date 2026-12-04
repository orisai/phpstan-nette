<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Support;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use OriPhpstan\Nette\Component\Adds\ComponentAddsValueExtension;
use OriPhpstan\Nette\Support\ComponentModelPackages;
use OriPhpstan\Trace\Support\PackageType;
use OriPhpstan\Trace\Support\ProjectInstalledVersions;
use OriPhpstan\Trace\Support\TestCode;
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
		$code = $this->testCode('closed', null, null, [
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
			$this->testCode('open', null, null, $autoload)->isExcluded($this->dir . '/tests/Unit/A.php'),
		);
		self::assertFalse(
			$this->testCode('closed', true, null, $autoload)->isExcluded($this->dir . '/tests/Unit/A.php'),
		);
		self::assertTrue(
			$this->testCode('open', false, null, $autoload)->isExcluded($this->dir . '/tests/Unit/A.php'),
		);

		$configured = $this->testCode('closed', null, [$this->dir . '/other'], $autoload);
		self::assertFalse($configured->isExcluded($this->dir . '/tests/Unit/A.php'));
		self::assertTrue($configured->isExcluded($this->dir . '/other/D.php'));
	}

	// A change of the project type or of autoload-dev changes the value the file's facts depend on.
	public function testTheValueFollowsTheProjectTypeAndComposerJson(): void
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
		self::assertSame('test', $value($this->testCode('closed', null, null, $autoload)));
		self::assertSame('', $value($this->testCode('open', null, null, $autoload)));
		self::assertSame('', $value($this->testCode('closed', null, null, ['psr-4' => ['Tests\\' => 'probes/']])));
		self::assertSame(
			'tests/Unit/A.php',
			(new ComponentAddsValueExtension(
				$packages,
				$this->testCode('closed', null, null, []),
				$this->dir,
				new NoConfiguredCalls(),
			))
				->keyToResultCache($file),
		);
	}

	/**
	 * @param 'open'|'closed' $projectType
	 * @param list<string>|null $testPaths
	 * @param array<string, mixed> $autoloadDev
	 */
	private function testCode(string $projectType, ?bool $fromTests, ?array $testPaths, array $autoloadDev): TestCode
	{
		FileSystem::write(
			$this->dir . '/composer.json',
			Json::encode(['name' => 'acme/app'] + ($autoloadDev === [] ? [] : ['autoload-dev' => $autoloadDev])),
		);
		$installed = ProjectInstalledVersions::fromRawData([
			[
				'root' => ['name' => 'acme/app', 'install_path' => $this->dir],
				'versions' => [self::PACKAGE => []],
			],
		], self::PACKAGE);

		return new TestCode($fromTests, $testPaths, new PackageType($projectType), $installed, $this->dir);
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
