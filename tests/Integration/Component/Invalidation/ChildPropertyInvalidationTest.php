<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function explode;
use function preg_match;

// A parent reading a property holding a form that only its subclasses declare. A closed project joins the subclasses'
// properties: an edit of the subclass adding the field re-analyses the parent and the subclass, a sibling not declaring
// the property appearing re-analyses the parent and the sibling (the parent's hierarchy value). An open project reads
// the abstract parent strictly, as what a subclass elsewhere may hold: either edit re-analyses the edited file alone.
final class ChildPropertyInvalidationTest extends BaseTestCase
{

	private const CERTAIN = 'Base.php:14 :: orisai.nette.component.noSuchComponent :: '
		. "Form component 'other' does not exist.";

	private const POSSIBLE = 'Base.php:14 :: orisai.nette.component.possiblyNoSuchComponent :: '
		. "Form component 'other' may not exist.";

	/**
	 * @return iterable<string, array{string, bool}>
	 */
	public static function provideProjects(): iterable
	{
		foreach (['forked workers' => false, 'spawned workers' => true] as $workers => $spawned) {
			yield 'open, ' . $workers => ['open', $spawned];
			yield 'closed, ' . $workers => ['closed', $spawned];
		}
	}

	/**
	 * @dataProvider provideProjects
	 */
	public function testTheParentsReadFollowsItsSubclasses(string $type, bool $spawned): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-child-property-' . $type,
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

		$closed = $type === 'closed';
		try {
			$scenario->write('Base.php', self::base());
			$scenario->write('Child.php', self::child(''));
			$scenario->write('Unrelated.php', self::unrelated('1'));
			$scenario->write('tests/.keep', '');
			$first = $scenario->settle();
			self::assertSame(
				[$closed ? self::CERTAIN : self::POSSIBLE],
				self::findings($first),
				$first->getErrorText(),
			);

			$warm = $scenario->run();
			self::assertSame(0, $warm->getReanalysedFiles(), $warm->getDiagnostics());

			$scenario->write('Child.php', self::child('$this->form->addText(\'other\');'));
			$adding = $scenario->run();
			self::assertSame(
				$closed ? ['Base.php', 'Child.php'] : ['Child.php'],
				$adding->getAnalysedFiles(),
				$adding->getDiagnostics(),
			);
			$settled = $scenario->settle();
			self::assertSame($closed ? [] : [self::POSSIBLE], self::findings($settled));
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->write('Sibling.php', self::sibling());
			$sibling = $scenario->run();
			self::assertSame(
				$closed ? ['Base.php', 'Sibling.php'] : ['Sibling.php'],
				$sibling->getAnalysedFiles(),
				$sibling->getDiagnostics(),
			);
			$settled = $scenario->settle();
			self::assertSame([self::POSSIBLE], self::findings($settled));
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->write('Unrelated.php', self::unrelated('2'));
			$edited = $scenario->run();
			self::assertSame(['Unrelated.php'], $edited->getAnalysedFiles());
			self::assertSame([self::POSSIBLE], self::findings($edited));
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
			if (preg_match('~ :: orisai\.nette\.~', $line) === 1) {
				$findings[] = $line;
			}
		}

		return $findings;
	}

	private static function base(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

/**
 * @property Form $form
 */
abstract class Base extends Control
{

	public function handleRead(): void
	{
		$this->form['other']->getName();
	}

}

PHP;
	}

	private static function child(string $statement): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

final class Child extends Base
{

	protected Form \$form;

	public function __construct()
	{
		\$this->form = new Form();
		\$this->form->addText('name');
		$statement
	}

}

PHP;
	}

	private static function sibling(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class Sibling extends Base
{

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
