<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Parity\ComponentTreeParityRule;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_diff;
use function dirname;
use function explode;
use function ksort;
use function preg_match;
use function preg_match_all;
use function sort;
use function str_replace;
use function strlen;
use function strpos;
use function substr;
use const PHP_BINARY;
use const PREG_SET_ORDER;

// Every read of a literal child path of `$this` in the fixtures of the suite: the type the analysis gives it against the
// class the component tree answers, read in one analysis of the fixtures by ComponentTreeParityRule. The type is the
// tree's wherever the tree knows a class, so a difference is a read whose type does not come from the tree: an absence
// the Forms shape proves, or the fallback to the Forms shape where the tree knows no class, which no fixture reaches.
// A read both leave unknown, or answer alike, is no difference.
final class ComponentTreeParityTest extends BaseTestCase
{

	private const PREFIX = 'Tests\\OriPhpstan\\Nette\\';

	private const DIFFERENCES = [
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		// A capitalised name, which no factory answers (phpstan-nette types it by createComponentGrid()).
		// A child the checking method assigns itself (also below).
		'Doubles/Component/BranchOutcomes/RefusedArmsControl.php:14:held' => '~Doubles\\Component\\BranchOutcomes\\RefusedArmsChild ->  maybe',
		'Doubles/Component/BranchOutcomes/RefusedArmsControl.php:41:held' => '~Doubles\\Component\\BranchOutcomes\\RefusedArmsChild ->  maybe',
		'Doubles/Component/Existence/ExistencePresenter.php:29:Grid' => 'Nette\\Application\\UI\\Control ->  maybe',
		// A child the reading method assigns itself: the class-level answer sees no add before the read.
		'Doubles/Component/Tracing/NamedChildrenFixture.php:28:held' => 'Nette\\Application\\UI\\Control ->  maybe',
		// A field a callback stored on an event adds: the Forms trace runs the callback and types the field, the tree knows
		// it only as possibly there (also below).
		'Unit/Forms/Component/Fixtures/DumpType/MCallbackDeferredStoredStaysUnknown.php:52:form-deferred' => 'TextInput ->  maybe',
		// A field a callback stored on an event adds: the Forms trace runs the callback and types the field, the tree knows
		// it only as possibly there.
		'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:137:literalParam-viaParam' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:139:captured-viaCapture' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:141:arrayCallable-viaHandler' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:144:onControl-viaButton' => 'TextInput ->  maybe',
		// A child a `@form-adds` tag names the class of: the Forms trace takes the tag's class, the tree the class the
		// tagged body creates.
		'Unit/Forms/Component/Fixtures/DumpType/MFormAddsTagKeepsBodyModifiers.php:90:form-note' => 'TextArea -> TextInput happens',
		'Unit/Forms/Component/Fixtures/DumpType/MFormAddsTagKeepsBodyModifiers.php:91:form-two' => 'SelectBox -> TextInput happens',
		// A field a hand-over or an element write outside the builder adds: the Forms trace types it, the tree knows it
		// only as possibly there.
		'Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:62:form-written' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:68:form-filled' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:69:form-written' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:93:control-form-filled' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpTypePhp84/EventStoredFirstClassCallable.php:34:form-viaHandler' => 'TextInput ->  maybe',
		// An abstract factory declaring IComponent, implemented by concrete subclasses creating a form (one of them, in the
		// Mixed and Required pairs, a TextInput): the read is typed by the Forms shape, the tree keeps the declared class.
		'Unit/Forms/Inference/Fixtures/ClosedCheckedNames/ClosedOverrideAbstractFactory.php:14:form' => 'Nette\\Application\\UI\\Form -> Nette\\ComponentModel\\IComponent happens',
		'Unit/Forms/Inference/Fixtures/ClosedCheckedNames/ClosedOverrideAbstractMixed.php:14:form' => 'Nette\\Application\\UI\\Form -> Nette\\ComponentModel\\IComponent happens',
		'Unit/Forms/Inference/Fixtures/ClosedCheckedNames/ClosedOverrideRequired.php:14:form' => 'Nette\\Application\\UI\\Form -> Nette\\ComponentModel\\IComponent happens',
		// A row of a multiplier read by a literal name: phpstan-nette's mixed stays where the tree knows only IComponent.
		'Unit/Forms/Inference/Fixtures/DynamicForm.php:411:items-5' => 'mixed -> Nette\\ComponentModel\\IComponent maybe',
		'Unit/Forms/Inference/Fixtures/Rule/CheckedNames/CheckedOverrideAbstractFactory.php:14:form' => 'Nette\\Application\\UI\\Form -> Nette\\ComponentModel\\IComponent happens',
		'Unit/Forms/Inference/Fixtures/Rule/CheckedNames/CheckedOverrideAbstractMixed.php:14:form' => 'Nette\\Application\\UI\\Form -> Nette\\ComponentModel\\IComponent happens',
		'Unit/Forms/Inference/Fixtures/Rule/CheckedNames/CheckedOverrideRequired.php:14:form' => 'Nette\\Application\\UI\\Form -> Nette\\ComponentModel\\IComponent happens',
		// A child the reading method assigns itself (the `unset()` after a guard).
		'Unit/Forms/Inference/Fixtures/Rule/FormCloneBranchOutcomes.php:160:plain' => '~Unit\\Forms\\Inference\\Fixtures\\Rule\\FormCloneHolding ->  maybe',
		// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	];

	public function testTheTypesComeFromTheTreeButForTheListedReads(): void
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('The differences are pinned for the primary dependency profile.');
		}

		$root = dirname(__DIR__, 3);
		$files = [];
		foreach (Finder::findFiles('*.php')->from($root)->exclude('Corpus') as $file) {
			$path = (string) $file;
			if (
				strpos($path, '/Tree/Parity/') === false
				&& preg_match('~\$this\[[\'"]|\$this->getComponent\(~', FileSystem::read($path)) === 1
			) {
				$files[] = $path;
			}
		}

		sort($files);
		$isolated = IsolatedPhpstanConfig::create(__DIR__ . '/Parity/parity.neon');
		try {
			$process = new Process(
				[
					PHP_BINARY,
					dirname($root) . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					...$files,
					'-c',
					$isolated->getConfigPath(),
					'--error-format=raw',
					'--no-progress',
					'--memory-limit=4G',
				],
				dirname($root),
			);
			$process->setTimeout(600.0);
			$process->run();
			$out = $process->getOutput() . $process->getErrorOutput();
		} finally {
			$isolated->cleanup();
		}

		preg_match_all(
			'~^(?<file>.+?\.php):(?<line>\d+):' . ComponentTreeParityRule::PREFIX . '\|(?<rest>.*)$~m',
			$out,
			$matches,
			PREG_SET_ORDER,
		);
		self::assertNotSame([], $matches, $out);

		$differences = [];
		foreach ($matches as $match) {
			$parts = explode('|', $match['rest']);
			$old = strpos($parts[1], '\\') === false ? [] : explode(',', $parts[1]);
			$new = $parts[2] === '-' || $parts[2] === '' ? [] : explode(',', $parts[2]);
			$oldKnown = array_diff($old, ['Nette\\ComponentModel\\IComponent']) !== [];
			if ($old === $new || ($new === [] && !$oldKnown)) {
				continue;
			}

			$key = substr($match['file'], strlen($root) + 1) . ':' . $match['line'] . ':' . $parts[0];
			$differences[$key] = self::short($parts[1]) . ' -> ' . self::short($parts[2]) . ' ' . ($parts[3] ?? '');
		}

		ksort($differences);
		self::assertSame(self::DIFFERENCES, $differences);
	}

	private static function short(string $classes): string
	{
		return str_replace([self::PREFIX, 'Nette\\Forms\\Controls\\'], ['~', ''], $classes);
	}

}
