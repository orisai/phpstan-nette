<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use function dirname;
use function sprintf;

// The PHPStan releases the library's reach into PHPStan internals was verified against: the service definitions and
// sources PharServiceWiringTest pins, and the result cache, parser and typing behaviour docs/internals/phpstan-engine.md
// and phpstan-workarounds.md describe. A newer release fails here until it is checked, so a change of an internal the
// library relies on cannot pass CI unnoticed.
final class CheckedPhpstanTest extends BaseTestCase
{

	private const OLDEST = '2.3.5';

	private const NEWEST = '2.3.6';

	public function testInstalledPhpstanWasChecked(): void
	{
		self::assertTrue(
			InstalledVersionsGuard::satisfies('phpstan/phpstan', '<=' . self::NEWEST),
			sprintf(
				'phpstan/phpstan %s is newer than %s, the newest release the library\'s use of PHPStan internals was'
				. ' checked against. Read the phpstan-src changes since %s (conf/parsers.neon, conf/services.neon,'
				. ' ResultCacheManager, IssetabilityDescriptor, the Collector and Rule scope types, @api tags), run'
				. ' make phpstan and make tests in every profile, re-check docs/internals/phpstan-workarounds.md and'
				. ' phpstan-engine.md, add per-version expectations where the behaviour differs (PharServiceWiringTest),'
				. ' then raise %s::NEWEST.',
				InstalledVersionsGuard::version('phpstan/phpstan') ?? 'none',
				self::NEWEST,
				self::NEWEST,
				self::class,
			),
		);
	}

	public function testOldestCheckedIsTheDeclaredFloor(): void
	{
		$composer = Json::decode(FileSystem::read(dirname(__DIR__, 3) . '/composer.json'), Json::FORCE_ARRAY);

		self::assertSame('^' . self::OLDEST, $composer['require']['phpstan/phpstan'] ?? null);
		self::assertTrue(InstalledVersionsGuard::satisfies('phpstan/phpstan', '>=' . self::OLDEST));
	}

}
