<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference;

use Nette\Utils\FileSystem;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\FormShapeTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_diff;
use function array_map;
use function array_values;
use function assert;
use function dirname;
use function explode;
use function implode;
use function is_string;
use function preg_replace;
use function rtrim;
use function sort;
use function sprintf;
use function str_replace;
use function strpos;
use const PHP_BINARY;
use const PHP_VERSION_ID;

/**
 * A form built from configuration rows has an open shape: every forms rule and type on it, in every context, pinned as
 * the full analysis reports it.
 */
final class InferenceDynamicFormSnapshotTest extends FormShapeTestCase
{

	public function testADynamicFormDegradesToTheOpenTypesAndClaimsNothingCertainAboutItsFields(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		self::assertSame(
			$this->normalize(self::expected(), $projectRoot),
			$this->normalize(self::analyse([]), $projectRoot),
		);
	}

	/**
	 * With phpstan/phpstan-nette's component-model extension off the answer differs only in the getComponent('code')
	 * reads it types as mixed~null.
	 */
	public function testTheLibrarysAnswerAloneDiffersOnlyInTheReadsPhpstanNetteTypes(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$both = explode("\n", $this->normalize(self::expected(), $projectRoot));
		$alone = explode("\n", $this->normalize(
			self::analyse(['netteComponentModelDynamicReturnType' => false]),
			$projectRoot,
		));

		$onlyBoth = array_values(array_diff($both, $alone));
		$onlyAlone = array_values(array_diff($alone, $both));
		self::assertNotSame([], $onlyBoth);
		self::assertSame(
			$onlyAlone,
			str_replace('Dumped type: mixed~null', 'Dumped type: Nette\\ComponentModel\\IComponent', $onlyBoth),
		);
		foreach ($onlyBoth as $line) {
			self::assertStringEndsWith(':Dumped type: mixed~null', $line);
		}

		if (PHP_VERSION_ID >= 80_200) {
			$mapped = 'DynamicForm.php:179:Form field %s has no matching property on mapped type'
				. ' Tests\\OriPhpstan\\Nette\\Unit\\Forms\\Inference\\Fixtures\\DynamicFormDto.';
			self::assertContains('tests/Unit/Forms/Inference/Fixtures/' . sprintf($mapped, 'extra'), $alone);
			self::assertContains('tests/Unit/Forms/Inference/Fixtures/' . sprintf($mapped, 'lines'), $alone);
		}
	}

	/**
	 * PHPStan's AST cache keeping one file evicts the form's file while it is analysed, as a project of more files than
	 * the cache keeps does.
	 */
	public function testTheAnswerIsTheSameWhereAnotherFileReadMeanwhileEvictsTheFormsFile(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$form = [];
		foreach (explode("\n", $this->normalize(
			self::analyse(['cache.nodesByStringCountMax' => 1], 'DynamicForm.php', 'Integration.php'),
			$projectRoot,
		)) as $line) {
			if (strpos($line, 'tests/Unit/Forms/Inference/Fixtures/DynamicForm.php:') === 0) {
				$form[] = $line;
			}
		}

		self::assertSame($this->normalize(self::expected(), $projectRoot), implode("\n", $form) . "\n");
	}

	private static function expected(): string
	{
		$expected = FileSystem::read(
			self::fixtures() . (InstalledVersionsGuard::satisfies(
				'nette/forms',
				'^3.2',
			) ? '/DynamicForm.expected' : '/DynamicForm.forms31.expected'),
		);
		if (InstalledVersionsGuard::satisfies('nette/forms', '>=3.3.2')) {
			// An upload control the analysis cannot resolve reads UploadControl::getValue() as declared, a list from 3.3.2.
			$expected = str_replace('array<Nette\Http\FileUpload>', 'list<Nette\Http\FileUpload>', $expected);
		}

		if (PHP_VERSION_ID < 80_200) {
			// A mapped object takes a field it has no property of as a dynamic property, deprecated from PHP 8.2.
			$expected = preg_replace('~^.*has no matching property on mapped type.*\n~m', '', $expected);
			assert(is_string($expected));
		}

		return $expected;
	}

	/**
	 * @param array<string, mixed> $parameters
	 */
	private static function analyse(array $parameters, string ...$files): string
	{
		$projectRoot = dirname(__DIR__, 4);
		$isolated = IsolatedPhpstanConfig::create(
			self::fixtures() . '/integration-snapshot.neon',
			[],
			null,
			$parameters,
		);
		try {
			$process = new Process(
				[
					PHP_BINARY,
					$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'--no-progress',
					'--level=max',
					'--error-format=raw',
					'-c',
					$isolated->getConfigPath(),
					...array_map(
						static fn (string $file): string => self::fixtures() . '/' . $file,
						$files === [] ? ['DynamicForm.php'] : $files,
					),
				],
				$projectRoot,
			);
			$process->run();

			return $process->getOutput();
		} finally {
			$isolated->cleanup();
		}
	}

	private static function fixtures(): string
	{
		return dirname(__DIR__, 3) . '/Unit/Forms/Inference/Fixtures';
	}

	private function normalize(string $raw, string $projectRoot): string
	{
		$lines = [];
		foreach (explode("\n", str_replace($projectRoot . '/', '', $raw)) as $line) {
			$line = rtrim($line);
			if ($line !== '') {
				$lines[] = $line;
			}
		}

		sort($lines);

		return implode("\n", $lines) . "\n";
	}

}
