<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function explode;
use function preg_match;

// A protected property holding a form stays closed in a closed project where no counted subclass accesses it
// (Finality::accessorsOf(), tracked under the writes key). An edit of the subclass body starting to access it
// re-analyses the class reading the property and the subclass, the read becoming possible; taking the access back
// moves it back; an edit of an unrelated file re-analyses that file alone. An open project reads the concrete class
// strictly: the subclass edit re-analyses the subclass alone.
final class PropertyAccessInvalidationTest extends BaseTestCase
{

	private const CERTAIN = 'Holder.php:19 :: orisai.nette.component.noSuchComponent :: '
		. "Form component 'other' does not exist.";

	private const POSSIBLE = 'Holder.php:19 :: orisai.nette.component.possiblyNoSuchComponent :: '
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
	public function testASubclassStartingToAccessTheProtectedFormMovesTheReads(string $type, bool $spawned): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-property-access-' . $type,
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
		$readers = $closed ? ['Holder.php', 'Sub.php'] : ['Sub.php'];
		try {
			$scenario->write('Holder.php', self::holder());
			$scenario->write('Sub.php', self::sub('$this->getName();'));
			$scenario->write('Unrelated.php', self::unrelated('1'));
			$scenario->write('tests/.keep', '');
			$first = $scenario->settle();
			self::assertSame([self::CERTAIN], self::findings($first), $first->getErrorText());

			$warm = $scenario->run();
			self::assertSame(0, $warm->getReanalysedFiles(), $warm->getDiagnostics());

			$scenario->write('Sub.php', self::sub('$this->form->addText(\'other\');'));
			$accessing = $scenario->run();
			self::assertSame($readers, $accessing->getAnalysedFiles(), $accessing->getDiagnostics());
			$settled = $scenario->settle();
			self::assertSame([$closed ? self::POSSIBLE : self::CERTAIN], self::findings($settled));
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->write('Sub.php', self::sub('$this->getName();'));
			$back = $scenario->run();
			self::assertSame($readers, $back->getAnalysedFiles(), $back->getDiagnostics());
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
			if (preg_match('~ :: orisai\.nette\.~', $line) === 1) {
				$findings[] = $line;
			}
		}

		return $findings;
	}

	private static function holder(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

class Holder extends Control
{

	protected Form $form;

	public function __construct()
	{
		$this->form = new Form();
		$this->form->addText('name');
	}

	public function handleRead(): void
	{
		$this->form['other']->getName();
	}

}

PHP;
	}

	private static function sub(string $statement): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class Sub extends Holder
{

	public function handleTouch(): void
	{
		$statement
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
