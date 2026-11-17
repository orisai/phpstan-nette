<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Version;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use function sprintf;

// The newest release of each supported Latte line whose generated code the post-processing was checked against
// (FamilyPatterns, the eliminators, FilterRewriter, the forms extraction). A patch release can change the generated
// code, as 3.1.8 did, so a newer one fails here until it is checked.
final class CheckedLatteTest extends BaseTestCase
{

	private const NEWEST = [
		'2' => '2.11.7',
		'3.0' => '3.0.27',
		'3.1' => '3.1.8',
	];

	public function testInstalledLatteWasChecked(): void
	{
		$line = InstalledVersionsGuard::latteLine();
		$newest = self::NEWEST[$line] ?? null;
		self::assertNotNull($newest, sprintf('Latte %s is not a supported line.', $line));

		self::assertTrue(
			InstalledVersionsGuard::satisfies('latte/latte', '<=' . $newest),
			sprintf(
				'latte/latte %s is newer than %s, the newest Latte %s release the post-processing of generated code was'
				. ' checked against. Compile the fixtures and the harvested corpus with both releases and diff the generated'
				. ' code; give every new shape a FamilyPatterns entry, an eliminator unit test and a typed spawn fixture'
				. ' (tests/Integration/Latte/Latte3/EchoEscapingPositionsSpawnTest); refresh the corpus (make corpus-harvest'
				. ' + make corpus-manifest) and compare its findings on both releases; update the verified versions in'
				. ' docs/README.md and docs/internals/latte-versions.md, then raise %s::NEWEST.',
				InstalledVersionsGuard::version('latte/latte') ?? 'none',
				$newest,
				$line,
				self::class,
			),
		);
	}

}
