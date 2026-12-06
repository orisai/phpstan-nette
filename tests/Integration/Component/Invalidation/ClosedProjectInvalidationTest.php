<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_values;
use function dirname;
use function explode;
use function preg_match;

// The class hierarchy index of a closed project (orisai/phpstan-trace Hierarchy\ClassHierarchy) decides whether the
// attachment trace follows a helper of a non-final control as final. A subclass overriding it, added in a new file
// nothing else names, re-analyses the control's file on the next warm run and turns the certain finding into a possible
// one; deleting it turns it back; an edit of an unrelated file re-analyses that file alone. A warm run tokenises
// nothing: it lists the scanned directories and hashes the scanned files (counted, never timed).
final class ClosedProjectInvalidationTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/closed-project.neon';

	private const CERTAIN = 'HelperControl.php:16 :: orisai.nette.component.unattachedParentAccess :: '
		. 'getForm() always throws Nette\InvalidStateException here.';

	private const POSSIBLE = 'HelperControl.php:16 :: orisai.nette.component.possiblyUnattachedParentAccess :: '
		. 'getForm() may throw Nette\InvalidStateException here.';

	/**
	 * @return iterable<string, array{bool}>
	 */
	public static function provideWorkers(): iterable
	{
		yield 'forked workers' => [false];
		yield 'spawned workers' => [true];
	}

	/**
	 * @dataProvider provideWorkers
	 */
	public function testANewSubclassInANewFileReanalysesTheControlAndAnUnrelatedEditNothingElse(bool $spawned): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-closed-hierarchy',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				['orisai.trace.testPaths' => [$paths[0] . '/tests']],
			)->getConfigPath(),
		);
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		try {
			$scenario->write('HelperControl.php', self::control());
			$scenario->write('Unrelated.php', self::unrelated('1'));
			$scenario->write('tests/.keep', '');
			$first = $scenario->settle();
			self::assertSame([self::CERTAIN], self::findings($first), $first->getErrorText());
			// The scanned files: the two of the corpus and the library's own scanFiles (in an installation, vendor files).
			$scanned = self::stats($first)['files'] ?? 0;
			self::assertSame(['files' => $scanned, 'hashed' => $scanned, 'tokenised' => 0], self::stats($first));

			$warm = $scenario->run();
			self::assertSame(0, $warm->getReanalysedFiles(), $warm->getDiagnostics());
			self::assertSame(['files' => $scanned, 'hashed' => $scanned, 'tokenised' => 0], self::stats($warm));

			$scenario->write('Overriding.php', self::overriding());
			$added = $scenario->run();
			self::assertSame(['HelperControl.php', 'Overriding.php'], $added->getAnalysedFiles());
			self::assertSame(
				['files' => $scanned + 1, 'hashed' => $scanned + 1, 'tokenised' => 1],
				self::stats($added),
			);
			$settled = $scenario->settle();
			self::assertSame([self::POSSIBLE], self::findings($settled));
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->delete('Overriding.php');
			$removed = $scenario->run();
			self::assertSame(['HelperControl.php'], $removed->getAnalysedFiles());
			$settled = $scenario->settle();
			self::assertSame([self::CERTAIN], self::findings($settled));
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->write('Unrelated.php', self::unrelated('2'));
			$edited = $scenario->run();
			self::assertSame(['Unrelated.php'], $edited->getAnalysedFiles());
			self::assertSame([self::CERTAIN], self::findings($edited));
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return list<string>
	 */
	private static function findings(AnalysisRun $run): array
	{
		$findings = [];
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if (
				$line !== ''
				&& $line !== '(no errors)'
				&& preg_match(
					'~' . HierarchyStatsRule::PREFIX . '\|~',
					$line,
				) !== 1
			) {
				$findings[] = $line;
			}
		}

		return array_values($findings);
	}

	/**
	 * @return array{files: int, hashed: int, tokenised: int}|null
	 */
	private static function stats(AnalysisRun $run): ?array
	{
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if (
				preg_match(
					'~' . HierarchyStatsRule::PREFIX . '\|files (\d+)\|directories \d+\|hashed (\d+)\|tokenised (\d+)~',
					$line,
					$match,
				) === 1
			) {
				return ['files' => (int) $match[1], 'hashed' => (int) $match[2], 'tokenised' => (int) $match[3]];
			}
		}

		return null;
	}

	private static function control(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

class HelperControl extends Control
{

	public function build(): void
	{
		$form = new Form();
		$input = new TextInput();
		$this->prepare($form, $input);
		$input->setRequired();
		$input->getForm();
	}

	protected function prepare(Form $form, TextInput $input): void
	{
		$input->setOption('x', 1);
	}

}

PHP;
	}

	private static function overriding(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

final class Overriding extends HelperControl
{

	protected function prepare(Form $form, TextInput $input): void
	{
		$form->addComponent($input, 'input');
	}

}

PHP;
	}

	private static function unrelated(string $value): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class Unrelated
{

	public function value(): int
	{
		return $value;
	}

}

PHP;
	}

}
