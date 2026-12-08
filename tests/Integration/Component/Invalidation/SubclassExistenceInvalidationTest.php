<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function explode;
use function preg_match;

// The existence of a child a subclass changes rests on the class hierarchy index in either project type
// (design-rulings.md 2026-12-08): a subclass in a new file nothing else names, its constructor not running the parent's
// adding 'note' and declaring createComponentEmail(), re-analyses the reading control's file and the new one on the next
// warm run, and the findings move; deleting it moves them back; an edit of an unrelated file re-analyses that file alone.
final class SubclassExistenceInvalidationTest extends BaseTestCase
{

	private const NOTE = 'OrderControl.php:15 :: orisai.nette.component.possiblyNoSuchComponent :: '
		. "Component 'note' may not exist on OrderControl.";

	private const EMAIL_NEVER = 'OrderControl.php:16 :: orisai.nette.component.noSuchComponent :: '
		. "Component 'email' does not exist on OrderControl.";

	private const EMAIL_POSSIBLE = 'OrderControl.php:16 :: orisai.nette.component.possiblyNoSuchComponent :: '
		. "Component 'email' may not exist on OrderControl.";

	private const FORM_NOTE = 'OrderControl.php:11 :: orisai.nette.component.possiblyNoSuchComponent :: '
		. "Form component 'note' may not exist.";

	/**
	 * @return iterable<string, array{string, bool, list<string>}>
	 */
	public static function provideProjects(): iterable
	{
		foreach (['forked workers' => false, 'spawned workers' => true] as $workers => $spawned) {
			// A parent reads only what it or its parents define: the subclass takes 'note' away, adds no 'email'.
			yield 'open, ' . $workers => ['open', $spawned, [self::NOTE, self::EMAIL_NEVER]];
			yield 'closed, ' . $workers => ['closed', $spawned, [self::NOTE, self::EMAIL_POSSIBLE]];
		}
	}

	/**
	 * @param list<string> $extended
	 *
	 * @dataProvider provideProjects
	 */
	public function testANewSubclassMovesTheReadsOfTheNamesItChanges(string $type, bool $spawned, array $extended): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-subclass-existence-' . $type,
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/' . $type . '-project.neon',
				$paths,
				$tmpDir,
				['orisai.trace.testPaths' => [$paths[0] . '/tests']],
			)->getConfigPath(),
		);
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		try {
			$scenario->write('OrderControl.php', self::control());
			$scenario->write('Unrelated.php', self::unrelated('1'));
			$scenario->write('tests/.keep', '');
			$first = $scenario->settle();
			self::assertSame([self::EMAIL_NEVER], self::findings($first), $first->getErrorText());

			$warm = $scenario->run();
			self::assertSame(0, $warm->getReanalysedFiles(), $warm->getDiagnostics());

			$scenario->write('Extended.php', self::extended());
			$added = $scenario->run();
			self::assertSame(['Extended.php', 'OrderControl.php'], $added->getAnalysedFiles());
			$settled = $scenario->settle();
			self::assertSame($extended, self::findings($settled));
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->delete('Extended.php');
			$removed = $scenario->run();
			self::assertSame(['OrderControl.php'], $removed->getAnalysedFiles());
			$settled = $scenario->settle();
			self::assertSame([self::EMAIL_NEVER], self::findings($settled));
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->write('Unrelated.php', self::unrelated('2'));
			$edited = $scenario->run();
			self::assertSame(['Unrelated.php'], $edited->getAnalysedFiles());
			self::assertSame([self::EMAIL_NEVER], self::findings($edited));
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return iterable<string, array{string, list<string>}>
	 */
	public static function provideFormProjects(): iterable
	{
		// The subclass's factory leaves 'note' out in either project type; it adds no name the class's own does not.
		yield 'open' => ['open', [self::FORM_NOTE]];
		yield 'closed' => ['closed', [self::FORM_NOTE]];
	}

	/**
	 * @param list<string> $extended
	 *
	 * @dataProvider provideFormProjects
	 */
	public function testANewSubclassOverridingTheFactoryMovesTheReadsOfTheForm(string $type, array $extended): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'forms-subclass-existence-' . $type,
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/' . $type . '-project.neon',
				$paths,
				$tmpDir,
				['orisai.trace.testPaths' => [$paths[0] . '/tests']],
			)->getConfigPath(),
		);

		try {
			$scenario->write('OrderControl.php', self::formControl());
			$scenario->write('Unrelated.php', self::unrelated('1'));
			$scenario->write('tests/.keep', '');
			$first = $scenario->settle();
			$before = self::findings($first);
			self::assertSame([], $before, $first->getErrorText());

			$scenario->write('Extended.php', self::formExtended());
			$added = $scenario->run();
			self::assertSame(['Extended.php', 'OrderControl.php'], $added->getAnalysedFiles());
			$settled = $scenario->settle();
			self::assertSame($extended, self::findings($settled));
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->delete('Extended.php');
			$removed = $scenario->run();
			self::assertSame(['OrderControl.php'], $removed->getAnalysedFiles());
			self::assertSame($before, self::findings($scenario->settle()));

			$scenario->write('Unrelated.php', self::unrelated('2'));
			$edited = $scenario->run();
			self::assertSame(['Unrelated.php'], $edited->getAnalysedFiles());
			self::assertSame($before, self::findings($edited));
		} finally {
			$scenario->cleanup();
		}
	}

	// The findings of the extension (PHPStan's own on the subclass's constructor left out).

	/**
	 * @return list<string>
	 */
	private static function findings(AnalysisRun $run): array
	{
		$findings = [];
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if (preg_match('~ :: orisai\.nette\.~', $line) === 1) {
				$findings[] = $line;
			}
		}

		return $findings;
	}

	private static function control(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

class OrderControl extends Control
{

	public function __construct()
	{
		$this->addComponent(new Leaf(), 'note');
	}

	public function render(): void
	{
		$this['note']->getName();
		$this['email']->getName();
	}

}

final class Leaf extends Control
{

}

PHP;
	}

	private static function extended(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class Extended extends OrderControl
{

	public function __construct()
	{
		// The parent's constructor, adding 'note', does not run.
	}

	protected function createComponentEmail(): Leaf
	{
		return new Leaf();
	}

}

PHP;
	}

	private static function formControl(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

class OrderControl extends Control
{

	public function render(): void
	{
		$this['form']['note']->getValue();
		$this['form']['email']->getValue();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('note');
		$form->addText('email');

		return $form;
	}

}

PHP;
	}

	private static function formExtended(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

final class Extended extends OrderControl
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('email');

		return $form;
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
