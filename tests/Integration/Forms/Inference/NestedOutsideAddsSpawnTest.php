<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function dirname;
use function explode;
use function glob;
use function preg_match;
use function str_replace;
use function strpos;

/**
 * What a method adds below a form other code built, and what is removed from a row of a replicator, is possible, the
 * other names certain. The comment of each read is its finding.
 */
final class NestedOutsideAddsSpawnTest extends BaseTestCase
{

	private const FIXTURES = __DIR__ . '/Fixtures/NestedOutsideAdds';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('nested-outside-adds');
		$files = glob(self::FIXTURES . '/*.php');
		foreach ($files === false ? [] : $files as $file) {
			$this->project->write('src/' . basename($file), FileSystem::read($file));
		}
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @dataProvider provideProcesses
	 */
	public function testEachReadIsJudgedByTheAddsBelowTheForm(int $processes): void
	{
		$expected = $this->expected('closed');
		self::assertNotSame([], $expected);
		self::assertSame($expected, $this->findings($processes, false));
	}

	/**
	 * @return iterable<string, array{int}>
	 */
	public static function provideProcesses(): iterable
	{
		yield 'one process' => [1];
		yield 'a process per file' => [4];
	}

	public function testCodeOutsideAScopeIsReadWhereTracedOnly(): void
	{
		self::assertSame($this->expected('traced'), $this->findings(4, true));
	}

	public function testAnEditOfTheAddingMethodReanalysesTheReaders(): void
	{
		self::assertSame($this->expected('closed'), $this->findings(4, false));
		$sub = FileSystem::read(self::FIXTURES . '/SubControl.php');

		$this->project->write('src/SubControl.php', str_replace("addText('sub')", "addText('renamed')", $sub));
		$expected = $this->expected('closed');
		foreach (['BaseControl.php', 'SubControl.php'] as $file) {
			foreach ($expected[$file] as $read => $_) {
				if (strpos($read, "'sub'") !== false) {
					$expected[$file][$read] = 'missing';
				}
			}
		}

		self::assertSame($expected, $this->findings(4, false));

		$this->project->write('src/SubControl.php', $sub);
		self::assertSame($this->expected('closed'), $this->findings(4, false));
	}

	public function testAnEditOfTheRemovalReanalysesTheReaders(): void
	{
		self::assertSame($this->expected('closed'), $this->findings(4, false));
		$removing = FileSystem::read(self::FIXTURES . '/RemovedFieldsPresenter.php');

		$this->project->write(
			'src/RemovedFieldsPresenter.php',
			str_replace("unset(\$row['stripped'])", "unset(\$row['renamed'])", $removing),
		);
		$expected = $this->expected('closed');
		foreach ($expected['RemovalsPresenter.php'] as $read => $_) {
			if (strpos($read, "'stripped'") !== false) {
				$expected['RemovalsPresenter.php'][$read] = strpos($read, 'isset') === false ? 'none' : 'always';
			}
		}

		self::assertSame($expected, $this->findings(4, false));

		$this->project->write('src/RemovedFieldsPresenter.php', $removing);
		self::assertSame($this->expected('closed'), $this->findings(4, false));
	}

	public function testAnEditOfTheConstantNamingTheComponentReanalysesTheReaders(): void
	{
		self::assertSame($this->expected('closed'), $this->findings(4, false));
		$names = FileSystem::read(self::FIXTURES . '/ComponentNames.php');

		$this->project->write(
			'src/ComponentNames.php',
			str_replace("NAMED = 'named'", "NAMED = 'plain'", $names),
		);
		$expected = $this->expected('closed');
		foreach ($expected['NamesPresenter.php'] as $read => $_) {
			if (strpos($read, "'otherConstant'") !== false) {
				$expected['NamesPresenter.php'][$read] = strpos($read, "'plain'") === false ? 'missing' : 'possible';
			}
		}

		self::assertSame($expected, $this->findings(4, false));

		$this->project->write('src/ComponentNames.php', $names);
		self::assertSame($this->expected('closed'), $this->findings(4, false));
	}

	/**
	 * @return array<string, array<string, string>> file => read => finding
	 */
	private function expected(string $mode): array
	{
		$expected = [];
		$files = glob(self::FIXTURES . '/*.php');
		foreach ($files === false ? [] : $files as $file) {
			foreach (explode("\n", FileSystem::read($file)) as $index => $line) {
				if (preg_match('~^\t+(.+); // (\w+)(?:, traced (\w+))?$~', $line, $match) !== 1) {
					continue;
				}

				$finding = $mode === 'traced' ? $match[3] ?? $match[2] : $match[2];
				$expected[basename($file)][($index + 1) . ' ' . $match[1]] = $finding;
			}
		}

		return $expected;
	}

	/**
	 * @return array<string, array<string, string>>
	 */
	private function findings(int $processes, bool $traced): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'level' => 5,
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
				],
				'stubFiles' => [
					dirname(__DIR__, 4) . '/tests/Unit/Forms/Component/Fixtures/ReplicatorRows/replicator.stub',
				],
				'projectType' => 'closed',
				'parallel' => [
					'maximumNumberOfProcesses' => $processes,
					'jobSize' => 1,
					'minimumNumberOfJobsPerProcess' => 1,
				],
				'orisai' => ['nette' => ['component' => ['scopes' => ['traceOutside' => $traced]]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($this->expected('closed') as $file => $reads) {
			foreach ($reads as $read => $_) {
				$findings[$file][$read] = 'none';
			}
		}

		foreach ($result['messages'] as $message) {
			if (preg_match(
				"~^Form component '\w+' (?:.* )?(does not exist|may not exist|always exists|never exists)\.~",
				$message['message'],
				$match,
			) !== 1) {
				continue;
			}

			$file = basename($message['file']);
			foreach ($findings[$file] ?? [] as $read => $_) {
				if ((int) $read === $message['line']) {
					$findings[$file][$read] = [
						'does not exist' => 'missing',
						'may not exist' => 'possible',
						'always exists' => 'always',
						'never exists' => 'never',
					][$match[1]];

					continue 2;
				}
			}

			$findings[$file][$message['line'] . ' not expected'] = $message['message'];
		}

		return $findings;
	}

}
