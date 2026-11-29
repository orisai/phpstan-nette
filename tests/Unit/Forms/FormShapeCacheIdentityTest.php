<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Tracing\Support\PhpstanConfigSalt;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function is_dir;
use function sys_get_temp_dir;
use function uniqid;

// The traced answers hold values the scope typer typed by PHPStan's scope: a stored answer is never served to another
// typer or under another PHPStan configuration.
final class FormShapeCacheIdentityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private string $dir;

	private int $computed = 0;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/form-shape-cache-identity-test-' . uniqid('', true);
	}

	protected function tearDown(): void
	{
		parent::tearDown();
		if (is_dir($this->dir)) {
			FileSystem::delete($this->dir);
		}
	}

	public function testAnotherTyperComputesTheAnswerAgain(): void
	{
		$this->answer($this->cache('typer-1', null));
		$this->answer($this->cache('typer-1', null));
		self::assertSame(1, $this->computed);

		$this->answer($this->cache('typer-2', null));
		self::assertSame(2, $this->computed);

		$this->answer($this->cache('typer-2', null));
		self::assertSame(2, $this->computed);
	}

	public function testAnotherPhpstanConfigurationComputesTheAnswerAgain(): void
	{
		$this->answer($this->cache('typer', $this->salt('a')));
		$this->answer($this->cache('typer', $this->salt('a')));
		self::assertSame(1, $this->computed);

		$this->answer($this->cache('typer', $this->salt('b')));
		self::assertSame(2, $this->computed);

		$this->answer($this->cache('typer', $this->salt('b')));
		self::assertSame(2, $this->computed);
	}

	private function answer(FormShapeCache $cache): void
	{
		$cache->rememberValidated('answer', function (): array {
			$this->computed++;

			return [FormShape::empty('A'), []];
		});
	}

	private function cache(string $typerVersion, ?PhpstanConfigSalt $configSalt): FormShapeCache
	{
		return new FormShapeCache(
			$this->dir,
			null,
			null,
			null,
			null,
			null,
			[],
			[],
			[],
			'',
			'',
			$typerVersion,
			$configSalt,
		);
	}

	private function salt(string $digest): PhpstanConfigSalt
	{
		return new PhpstanConfigSalt(self::getContainer(), [], [$digest]);
	}

}
