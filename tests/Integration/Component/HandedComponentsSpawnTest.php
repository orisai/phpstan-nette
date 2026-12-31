<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function dirname;
use function explode;
use function glob;
use function ksort;
use function preg_match;
use function sprintf;
use function str_replace;

/**
 * An add to a component a method returns or takes, which is of a name that is not constant, is reported once, at the
 * add. The comment of each line is its finding.
 */
final class HandedComponentsSpawnTest extends BaseTestCase
{

	private const FIXTURES = __DIR__ . '/Fixtures/HandedComponents';

	private const INSTALLED = <<<'PHP'
		<?php

		namespace Installed;

		final class Filling
		{

			public static function fill(\Nette\Forms\Container $container): void
			{
				$container->addText('installed');
			}

		}
		PHP;

	private const IDENTIFIER = 'orisai.nette.component.';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('handed-components');
		$files = glob(self::FIXTURES . '/*.php');
		foreach ($files === false ? [] : $files as $file) {
			$this->project->write('src/' . basename($file), FileSystem::read($file));
		}

		$this->project->write('vendor/installed/filling/Filling.php', self::INSTALLED);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @dataProvider provideProcesses
	 */
	public function testEachAddIsReportedOnce(int $processes): void
	{
		$expected = $this->expected();
		self::assertNotSame([], $expected);
		self::assertSame($expected, $this->findings($processes));
		self::assertSame($expected, $this->findings($processes), 'from the result cache');
	}

	/**
	 * @return iterable<string, array{int}>
	 */
	public static function provideProcesses(): iterable
	{
		yield 'one process' => [1];
		yield 'a process per file' => [4];
	}

	public function testAnEditOfTheCallMovesTheFindingOfTheOtherFile(): void
	{
		self::assertSame($this->expected(), $this->findings(4));
		$home = FileSystem::read(self::FIXTURES . '/HomeControl.php');
		$this->project->write(
			'src/HomeControl.php',
			str_replace(
				['Helper::fill($form);', '$this->fillShared($form);'],
				['Helper::fill($this[\'form\']);', '$this->fillShared($this[\'form\']);'],
				$home,
			),
		);
		$expected = $this->expected();
		unset($expected['Helper.php:13']);
		$expected['Adding.php:12'] = 'Adding::fillShared() handed unnamed by OtherControl::render()';
		self::assertSame($expected, $this->findings(4));

		$this->project->write('src/HomeControl.php', $home);
		self::assertSame($this->expected(), $this->findings(4));
	}

	public function testAnEditOfTheAddMovesItsFinding(): void
	{
		self::assertSame($this->expected(), $this->findings(4));
		$helper = FileSystem::read(self::FIXTURES . '/Helper.php');
		$add = "\t\t\$container->addText('helped');";
		$this->project->write('src/Helper.php', str_replace($add, "\n" . $add, $helper));
		$expected = $this->expected();
		$expected['Helper.php:14'] = $expected['Helper.php:13'];
		unset($expected['Helper.php:13']);
		ksort($expected);
		self::assertSame($expected, $this->findings(4));

		$this->project->write('src/Helper.php', str_replace($add, "\t\t\$container->getControls();", $helper));
		unset($expected['Helper.php:14']);
		self::assertSame($expected, $this->findings(4));
	}

	/**
	 * @return array<string, string> file and line => finding
	 */
	private function expected(): array
	{
		$expected = [];
		$files = glob(self::FIXTURES . '/*.php');
		foreach ($files === false ? [] : $files as $file) {
			foreach (explode("\n", FileSystem::read($file)) as $index => $line) {
				if (preg_match('~; // (.+)$~', $line, $match) === 1) {
					$expected[basename($file) . ':' . ($index + 1)] = $match[1];
				}
			}
		}

		ksort($expected);

		return $expected;
	}

	/**
	 * @return array<string, string>
	 */
	private function findings(int $processes): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'level' => 5,
				'bootstrapFiles' => [
					dirname(__DIR__, 3) . '/tests/autoload.php',
				],
				'projectType' => 'closed',
				'scanDirectories' => [$this->project->path('vendor/installed')],
				'parallel' => [
					'maximumNumberOfProcesses' => $processes,
					'jobSize' => 1,
					'minimumNumberOfJobsPerProcess' => 1,
				],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			$identifier = $message['identifier'] ?? '';
			if (
				$identifier !== self::IDENTIFIER . 'changeNotFollowed'
				&& $identifier !== self::IDENTIFIER . 'outsideAdd'
			) {
				continue;
			}

			$key = basename($message['file']) . ':' . $message['line'];
			self::assertArrayNotHasKey($key, $findings);
			$findings[$key] = self::finding(
				$message['message'],
				(string) $this->project->tipOf($message['file'], $message['line'], $message['message']),
			);
		}

		ksort($findings);

		return $findings;
	}

	private static function finding(string $message, string $tip): string
	{
		$namespace = __NAMESPACE__ . '\Fixtures\HandedComponents\\';
		[$message, $tip] = str_replace([$namespace, 'HomeControl::'], '', [$message, $tip]);
		$end = 'which the analysis does not follow\.$~';
		if (preg_match(
			'~^(.+) adds to (?:a component handed to it that is of a name that is not constant|(each) component a loop hands to it), '
				. $end,
			$message,
			$match,
		) === 1) {
			preg_match('~ Handed over by (.+)\.$~', $tip, $by);

			return sprintf('%s handed %s by %s', $match[1], $match[2] ?? 'unnamed', $by[1] ?? '');
		}

		if (preg_match(
			'~^(.+) adds to (?:a component of a name that is not constant|(each) component of .+), ' . $end,
			$message,
			$match,
		) === 1) {
			return $match[1] . ' ' . ($match[2] ?? 'unnamed');
		}

		if (preg_match(
			'~^(\w+) hands (?:a component of a name that is not constant|(each) of its components) to '
				. 'Installed\\\\Filling::fill\(\), which adds to it, and the analysis does not follow it\.$~',
			$message,
			$match,
		) === 1) {
			return $match[1] . ' installed ' . ($match[2] ?? 'one');
		}

		return preg_match(
			'~^(\w+) hands OtherControl to open\(\), which adds .+ does not allow it\.$~',
			$message,
			$match,
		) === 1
			? $match[1] . ' outside'
			: $message;
	}

}
