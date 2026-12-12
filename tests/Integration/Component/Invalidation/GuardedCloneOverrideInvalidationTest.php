<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function explode;
use function preg_match;
use function str_replace;

// In a closed project a clone of `$this` inside a presence check is proven from the class's factory and from each
// scanned subclass's override (design-rulings.md, "The outcome a branch is entered on"): an edit of an override to give
// no form re-analyses the clone and the override's file, a new subclass overriding the factory re-analyses the clone and
// the new file, its deletion the clone alone, an unrelated edit that file alone; the warm run reports what a cold run
// reports. A generated double of the class, counted, keeps the clone possible (its stub factory gives no form) and
// re-analyses the clone; not counted, it re-analyses its own file alone.
final class GuardedCloneOverrideInvalidationTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/closed-project.neon';

	private const FINDING = 'GuardedBase.php:11 :: orisai.nette.forms.cloneNotSupported :: Cloning GuardedBase throws'
		. ' Nette\NotImplementedException: nette/forms does not support cloning a form or container.';

	private const POSSIBLE = 'GuardedBase.php:11 :: orisai.nette.forms.possiblyCloneNotSupported :: Cloning GuardedBase'
		. ' may throw Nette\NotImplementedException: nette/forms does not support cloning a form or container.';

	public function testAnOverrideAndASubclassReJudgeTheClone(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-inval-guarded-clone-override',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
			)->getConfigPath(),
		);

		try {
			$scenario->write('GuardedBase.php', self::base());
			$scenario->write('GuardedOverride.php', self::override('GuardedOverride', 'new Form()'));
			$scenario->write('Unrelated.php', self::unrelated('1'));
			$settled = $scenario->settle();
			self::assertSame([self::FINDING], self::findings($settled));
			self::assertSame(0, $scenario->run()->getReanalysedFiles());

			$scenario->write('GuardedOverride.php', self::override('GuardedOverride', 'new TextInput()'));
			$edited = $scenario->run();
			self::assertSame(
				['GuardedBase.php', 'GuardedOverride.php'],
				$edited->getAnalysedFiles(),
				$edited->getDiagnostics(),
			);
			self::assertSame([self::POSSIBLE], self::findings($edited));
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
			self::assertSame([self::POSSIBLE], self::findings($scenario->cold()));

			$scenario->write('GuardedOverride.php', self::override('GuardedOverride', 'new Form()'));
			$restored = $scenario->run();
			self::assertSame(['GuardedBase.php', 'GuardedOverride.php'], $restored->getAnalysedFiles());
			self::assertSame([self::FINDING], self::findings($restored));

			$scenario->write('GuardedSecond.php', self::override('GuardedSecond', 'new TextInput()'));
			$added = $scenario->run();
			self::assertSame(
				['GuardedBase.php', 'GuardedSecond.php'],
				$added->getAnalysedFiles(),
				$added->getDiagnostics(),
			);
			self::assertSame([self::POSSIBLE], self::findings($added));
			self::assertSame([self::POSSIBLE], self::findings($scenario->cold()));

			$scenario->delete('GuardedSecond.php');
			$deleted = $scenario->run();
			self::assertSame(['GuardedBase.php'], $deleted->getAnalysedFiles(), $deleted->getDiagnostics());
			self::assertSame([self::FINDING], self::findings($deleted));
			self::assertSame([self::FINDING], self::findings($scenario->cold()));

			$scenario->write('Unrelated.php', self::unrelated('2'));
			$unrelated = $scenario->run();
			self::assertSame(['Unrelated.php'], $unrelated->getAnalysedFiles(), $unrelated->getDiagnostics());
			self::assertSame([self::FINDING], self::findings($unrelated));
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return iterable<string, array{bool, string}>
	 */
	public static function provideDoubles(): iterable
	{
		yield 'counted' => [true, self::POSSIBLE];
		yield 'not counted' => [false, self::FINDING];
	}

	/**
	 * @dataProvider provideDoubles
	 */
	public function testAGeneratedDoubleOfTheClassKeepsTheClonePossibleWhereTheDoublesCount(
		bool $counted,
		string $doubled
	): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-inval-guarded-clone-double',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				['orisai.trace.testPaths' => [$paths[0] . '/tests'], 'orisai.trace.countTestDoubles' => $counted],
			)->getConfigPath(),
		);

		try {
			$scenario->write('GuardedBase.php', self::base());
			$scenario->write('tests/.keep', '');
			self::assertSame([self::FINDING], self::findings($scenario->settle()));

			$scenario->write('tests/GuardedBaseTest.php', self::doubling());
			$doubledRun = $scenario->run();
			self::assertSame(
				$counted ? ['GuardedBase.php', 'tests/GuardedBaseTest.php'] : ['tests/GuardedBaseTest.php'],
				$doubledRun->getAnalysedFiles(),
				$doubledRun->getDiagnostics(),
			);
			self::assertSame([$doubled], self::findings($scenario->settle()));
			self::assertSame([$doubled], self::findings($scenario->cold()));

			$scenario->delete('tests/GuardedBaseTest.php');
			self::assertSame([self::FINDING], self::findings($scenario->settle()));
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
			if (preg_match('~ :: orisai\.nette\.forms\.~', $line) === 1) {
				$findings[] = $line;
			}
		}

		return $findings;
	}

	private static function base(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;

class GuardedBase extends Nette\Application\UI\Control
{

	public function copy(): void
	{
		if (isset($this['form'])) { $copy = clone $this; }
	}

	protected function createComponentForm(): IComponent
	{
		return new Form();
	}

}

PHP;
	}

	private static function override(string $class, string $created): string
	{
		return str_replace(['Override', 'CREATED'], [$class, $created], <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;

final class Override extends GuardedBase
{

	protected function createComponentForm(): IComponent
	{
		return CREATED;
	}

}

PHP);
	}

	private static function doubling(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class GuardedBaseTest extends PHPUnit\Framework\TestCase
{

	public function testCopy(): void
	{
		$this->createMock(GuardedBase::class)->copy();
		self::assertTrue(true);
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
