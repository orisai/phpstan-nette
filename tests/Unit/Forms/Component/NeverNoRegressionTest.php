<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component;

use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function substr_count;
use const PHP_BINARY;

/**
 * A string offset of an absent name on a closed FormShapeType, FormReplicatorType or FormValuesObjectShapeType answers
 * Maybe, never No, so the rule's message is the only one reported.
 */
final class NeverNoRegressionTest extends BaseTestCase
{

	public function testUnknownNameOnClosedShapeIsReportedOnlyOnce(): void
	{
		$this->assertOnlyOurMessage(
			'UnknownNameOnClosedShape.php',
			"Form component 'nope' does not exist.",
		);
	}

	public function testUnknownKeyOnClosedValuesShapeIsReportedOnlyOnce(): void
	{
		$this->assertOnlyOurMessage(
			'UnknownKeyOnClosedValuesShape.php',
			"Form field 'nope' is missing from the values: reading it warns and gives null.",
			["Form value 'nope'"],
			1,
		);
	}

	/** A replicator's createComponent() creates a row for a name its own children lack. */
	public function testUnknownNameOnClosedReplicatorOwnShapeIsARow(): void
	{
		$this->assertOnlyOurMessage(
			'UnknownNameOnClosedReplicatorOwnShape.php',
			'Dumped type: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{x: string}',
			["Form component 'nope' does not exist"],
			1,
		);
	}

	/**
	 * A name a closed shape lacks, read through the container model's walk, carries the rule's message and no second
	 * error from the core.
	 */
	public function testUnknownNameOnClosedShapeThroughWalkIsReportedOnlyOnce(): void
	{
		$this->assertOnlyOurMessage(
			'UnknownNameOnClosedShapeThroughWalk.php',
			"Form component 'nope' does not exist.",
			[
				'Call to an undefined method',
				'Access to an undefined property',
				'Cannot access offset',
			],
			3,
		);
	}

	/**
	 * A name a form-level shape lacks carries the rule's message on each member access and no second error from the
	 * core.
	 */
	public function testUnknownNameOnFormLevelShapeIsReportedOnlyOnce(): void
	{
		$this->assertOnlyOurMessage(
			'UnknownNameOnFormLevelShape.php',
			"Form component 'nope' does not exist.",
			[
				'Call to an undefined method',
				'Access to an undefined property',
				'Cannot access offset',
			],
			3,
		);
	}

	/**
	 * @param list<string> $alsoForbidden
	 */
	private function assertOnlyOurMessage(
		string $fixtureBasename,
		string $ourMessage,
		array $alsoForbidden = [],
		?int $expectedCount = null
	): void
	{
		$root = dirname(__DIR__, 4);
		$fixture = __DIR__ . '/Fixtures/RealAnalyse/' . $fixtureBasename;
		$isolated = IsolatedPhpstanConfig::create(__DIR__ . '/component-real.neon');

		try {
			$process = new Process(
				[
					PHP_BINARY,
					$root . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					$fixture,
					'-c',
					$isolated->getConfigPath(),
					'--error-format=raw',
					'--no-progress',
					'--memory-limit=2048M',
				],
				$root,
			);
			$process->setTimeout(120.0);
			$process->run();
			$out = $process->getOutput() . $process->getErrorOutput();

			self::assertStringContainsString($ourMessage, $out);
			self::assertStringNotContainsString('does not exist on', $out);

			foreach ($alsoForbidden as $forbidden) {
				self::assertStringNotContainsString($forbidden, $out);
			}

			if ($expectedCount !== null) {
				self::assertSame($expectedCount, substr_count($out, $ourMessage));
			}
		} finally {
			$isolated->cleanup();
		}
	}

}
