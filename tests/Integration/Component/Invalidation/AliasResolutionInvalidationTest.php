<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function explode;
use function preg_match;

// The class-keyed lookups resolve a name through a literal class_alias() of the scanned code (Finality::canonicalName());
// each records the resolution of the name it was asked (Finality::aliasDependency()). A file adding the alias of a
// declaration that never runs re-analyses the files resolving either name: the reader, the original's file (its adds
// facts resolve the name it declares; a dead declaration declares none) and the alias file; the reads of the old name
// become the original's, through an array access and getComponent() alike; deleting the alias file moves them back; an edit of an unrelated file re-analyses that file
// alone.
final class AliasResolutionInvalidationTest extends BaseTestCase
{

	private const GHOST = 'Reader.php:9 :: orisai.nette.component.noSuchComponent :: '
		. "Component 'ghost' does not exist on OldName.";

	private const EXTRA = 'Reader.php:11 :: orisai.nette.component.noSuchComponent :: '
		. "Form component 'extra' does not exist.";

	private const GHOST_BY_METHOD = 'Reader.php:12 :: orisai.nette.component.noSuchComponent :: '
		. "Component 'ghost' does not exist on OldName.";

	private const EXTRA_BY_METHOD = 'Reader.php:13 :: orisai.nette.component.noSuchComponent :: '
		. "Form component 'extra' does not exist.";

	private const READERS = ['NewName.php', 'Reader.php'];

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
	public function testAnAliasInAnotherFileMovesTheReadsResolvingTheName(string $type, bool $spawned): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'component-alias-resolution-' . $type,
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
			$scenario->write('NewName.php', self::newName());
			$scenario->write('OldName.php', self::oldName());
			$scenario->write('Reader.php', self::reader());
			$scenario->write('Unrelated.php', self::unrelated('1'));
			$scenario->write('tests/.keep', '');
			$first = $scenario->settle();
			self::assertSame([], self::findings($first), $first->getErrorText());

			$warm = $scenario->run();
			self::assertSame(0, $warm->getReanalysedFiles(), $warm->getDiagnostics());

			$scenario->write('Compat.php', self::compat());
			$added = $scenario->run();
			self::assertSame(['Compat.php', ...self::READERS], $added->getAnalysedFiles());
			$settled = $scenario->settle();
			self::assertSame(
				[self::EXTRA, self::GHOST_BY_METHOD, self::EXTRA_BY_METHOD, self::GHOST],
				self::findings($settled),
			);
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->delete('Compat.php');
			$removed = $scenario->run();
			self::assertSame(self::READERS, $removed->getAnalysedFiles());
			$settled = $scenario->settle();
			self::assertSame([], self::findings($settled));
			self::assertSame(self::findings($settled), self::findings($scenario->cold()));

			$scenario->write('Unrelated.php', self::unrelated('2'));
			$edited = $scenario->run();
			self::assertSame(['Unrelated.php'], $edited->getAnalysedFiles());
			self::assertSame([], self::findings($edited));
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

	private static function newName(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

class NewName extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');

		return $form;
	}

}

final class Leaf extends Control
{

}

PHP;
	}

	private static function oldName(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

if (false) {
	/** @deprecated use NewName */
	class OldName extends NewName
	{

		protected function createComponentGhost(): Leaf
		{
			return new Leaf();
		}

		protected function createComponentForm(): Form
		{
			$form = new Form();
			$form->addText('name');
			$form->addText('extra');

			return $form;
		}

	}
}

PHP;
	}

	private static function compat(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

class_alias(NewName::class, OldName::class);

PHP;
	}

	private static function reader(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class Reader
{

	public function read(OldName $old): void
	{
		$old['form']['name']->getValue();
		$old['ghost']->getName();
		$old['form']->getValues();
		$old['form']['extra']->getValue();
		$old->getComponent('ghost')->getName();
		$old->getComponent('form')->getComponent('extra')->getName();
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
