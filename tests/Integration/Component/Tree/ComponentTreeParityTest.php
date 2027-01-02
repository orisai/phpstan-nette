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

/**
 * Every read of a literal child path of `$this` in the fixtures: the type the analysis gives against the class the
 * component tree answers; each listed difference does not come from the tree.
 */
final class ComponentTreeParityTest extends BaseTestCase
{

	private const PREFIX = 'Tests\\OriPhpstan\\Nette\\';

	private const DIFFERENCES = [
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		// A name not starting with a lowercase letter, which no factory answers (phpstan-nette types it by its factory).
		// A child the checking method assigns itself (also below).
		'Doubles/Component/BranchOutcomes/RefusedArmsControl.php:14:held' => '~Doubles\\Component\\BranchOutcomes\\RefusedArmsChild ->  maybe',
		'Doubles/Component/BranchOutcomes/RefusedArmsControl.php:41:held' => '~Doubles\\Component\\BranchOutcomes\\RefusedArmsChild ->  maybe',
		'Doubles/Component/Existence/ExistencePresenter.php:29:Grid' => 'Nette\\Application\\UI\\Control ->  maybe',
		'Doubles/Component/Existence/NumericNamesControl.php:23:1' => 'Nette\\Application\\UI\\Control ->  maybe',
		// A field the reading method adds to the form first.
		'Doubles/Component/Access/App/SmallOrderControl.php:13:form-mine' => 'TextInput ->  maybe',
		// A child the reading method assigns itself: the class-level answer sees no add before the read.
		'Doubles/Component/Access/App/ClosedPresenter.php:53:form-order' => '~Doubles\\Component\\Access\\App\\OrderControl ->  maybe',
		'Unit/Component/ClosedProjectExistence/LazyReadJoinControl.php:18:form-name' => 'TextInput ->  maybe',
		'Doubles/Component/Tracing/NamedChildrenFixture.php:28:held' => 'Nette\\Application\\UI\\Control ->  maybe',
		// A child only a scope line of the class allows other code to add: the class-level answer reads no line.
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/TaggedControl.php:23:form-in-tagged' => 'TextInput ->  maybe',
		// A component of the class an override of offsetGet() declares, and its child: the tree knows the factory's.
		'Unit/Component/OverriddenReads/ConditionalReadControl.php:32:grid' => '~Unit\\Component\\OverriddenReads\\HoldingControl -> ~Unit\\Component\\OverriddenReads\\InnerControl happens',
		'Unit/Component/OverriddenReads/ConditionalReadControl.php:32:grid-held' => '~Unit\\Component\\OverriddenReads\\InnerControl ->  maybe',
		'Unit/Component/OverriddenReads/ConditionalReadControl.php:33:grid' => '~Unit\\Component\\OverriddenReads\\HoldingControl -> ~Unit\\Component\\OverriddenReads\\InnerControl happens',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:35:other' => '~Unit\\Component\\OverriddenReads\\HoldingControl -> ~Unit\\Component\\OverriddenReads\\InnerControl happens',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:35:other-held' => '~Unit\\Component\\OverriddenReads\\InnerControl ->  maybe',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:36:other' => '~Unit\\Component\\OverriddenReads\\HoldingControl -> ~Unit\\Component\\OverriddenReads\\InnerControl happens',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:37:other' => '~Unit\\Component\\OverriddenReads\\HoldingControl -> ~Unit\\Component\\OverriddenReads\\InnerControl happens',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:40:missing' => '~Unit\\Component\\OverriddenReads\\HoldingControl ->  maybe',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:40:missing-held' => '~Unit\\Component\\OverriddenReads\\InnerControl ->  unknown',
		// A field a callback stored on an event adds: the Forms trace runs the callback and types the field, the tree knows
		// it only as possibly there (also below).
		'Unit/Forms/Component/Fixtures/DumpType/MCallbackDeferredStoredStaysUnknown.php:51:form-deferred' => 'TextInput ->  maybe',
		// A field a callback stored on an event adds: the Forms trace runs the callback and types the field, the tree knows
		// it only as possibly there.
		'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:127:literalParam-viaParam' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:129:captured-viaCapture' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:131:arrayCallable-viaHandler' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MEventStoredCallbackSpellings.php:134:onControl-viaButton' => 'TextInput ->  maybe',
		// A child an `@orisai-nette-form-adds` tag names the class of: the Forms trace takes the tag's class, the tree the class the
		// tagged body creates.
		'Unit/Forms/Component/Fixtures/DumpType/MFormAddsTagKeepsBodyModifiers.php:90:form-note' => 'TextArea -> TextInput happens',
		'Unit/Forms/Component/Fixtures/DumpType/MFormAddsTagKeepsBodyModifiers.php:91:form-two' => 'SelectBox -> TextInput happens',
		// A field a hand-over or an element write outside the builder adds: the Forms trace types it, the tree knows it
		// only as possibly there.
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/BaseControl.php:27:form-in-sub' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/BaseControl.php:28:form-in-subGetter' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:15:direct-in-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:18:deep-in-below-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:21:conditional-in-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:24:local-in-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:27:localForm-in-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:30:written-in-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:33:handed-in-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:36:getter-in-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:39:getterForm-in-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:42:getterOfGetter-in-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:51:getterItself-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/ContainersPresenter.php:86:written-in-added' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:15:first-looped' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:16:second-looped' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:18:first-local' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:19:second-local' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:21:first-keyed' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:22:second-keyed' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:33:named-constant' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:35:named-otherConstant' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:37:first-listed' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:38:second-listed' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:40:first-counted' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:41:second-counted' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:43:first-handed' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:44:second-handed' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/NamesPresenter.php:49:first-in-below' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/SubControl.php:20:form-in-sub' => 'TextInput ->  maybe',
		'Integration/Forms/Inference/Fixtures/NestedOutsideAdds/SubControl.php:21:form-in-subGetter' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:62:form-written' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:68:form-filled' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:69:form-written' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MOutsideHandedNamesPossible.php:93:control-form-filled' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpTypePhp84/EventStoredFirstClassCallable.php:34:form-viaHandler' => 'TextInput ->  maybe',
		// A read the scope narrowed by `instanceof`: the narrowing stands, the tree answers every branch of a join.
		'Unit/Forms/Component/Fixtures/DumpTypeSubclassClosed/MAbstractFactoryRead.php:59:form' => 'Nette\\Application\\UI\\Form -> Nette\\ComponentModel\\IComponent happens',
		'Unit/Forms/Component/Fixtures/DumpTypeSubclassClosed/MAbstractFactoryRead.php:270:form' => 'Nette\\Application\\UI\\Form -> Nette\\ComponentModel\\IComponent happens',
		// A child the reading method assigns itself (the `unset()` after a guard).
		'Unit/Forms/Inference/Fixtures/Rule/FormCloneBranchOutcomes.php:160:plain' => '~Unit\\Forms\\Inference\\Fixtures\\Rule\\FormCloneHolding ->  maybe',
		// A field an event handler adds: the Forms trace types it, the tree knows it only as possibly there.
		'Unit/Forms/Inference/Fixtures/Rule/LaterAddsReadElsewhere.php:56:handled-viaHandler' => 'TextInput ->  maybe',
		// A row of a replicator read by a literal name: the Forms trace knows the class and the controls of a row.
		'Unit/Forms/Inference/Fixtures/Rule/CreatedRowExistenceCheck.php:18:form-rows-0' => '~Doubles\\Forms\\Form\\FormContainer -> Nette\\Forms\\Container happens',
		'Unit/Forms/Inference/Fixtures/Rule/CreatedRowExistenceCheck.php:53:form-rows-0' => '~Doubles\\Forms\\Form\\FormContainer -> Nette\\Forms\\Container happens',
		'Unit/Forms/Inference/Fixtures/Rule/ReplicatorRowRead.php:19:form-rows-0' => '~Doubles\\Forms\\Form\\FormContainer -> Nette\\Forms\\Container happens',
		'Unit/Forms/Inference/Fixtures/Rule/ReplicatorRowRead.php:20:form-rows-1-name' => 'TextInput ->  maybe',
		'Unit/Forms/Inference/Fixtures/Rule/ReplicatorRowRead.php:21:form-rows-2' => '~Doubles\\Forms\\Form\\FormContainer -> Nette\\Forms\\Container happens',
		'Unit/Forms/Inference/Fixtures/Rule/ReplicatorRowRead.php:22:form-rows-3' => '~Doubles\\Forms\\Form\\FormContainer -> Nette\\Forms\\Container happens',
		'Unit/Forms/Inference/Fixtures/Rule/ReplicatorRowRead.php:82:form-rows-0-sometimes' => 'TextInput ->  maybe',
		// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	];

	private const CLOSED_DIFFERENCES = [
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		// A child possibly there already, added by a call on a parameter that may be the same object.
		'Doubles/Component/DirectFactory/DirectFactoryControl.php:43:copy' => 'mixed -> Nette\\ComponentModel\\Container,Nette\\ComponentModel\\IComponent maybe',
		// A read the scope narrowed by `instanceof` (also above).
		'Unit/Forms/Component/Fixtures/DumpTypeSubclassClosed/MAbstractFactoryRead.php:59:form' => 'Nette\\Application\\UI\\Form -> Nette\\Application\\UI\\Form,TextInput happens',
		'Unit/Forms/Component/Fixtures/DumpTypeSubclassClosed/MAbstractFactoryRead.php:270:form' => 'Nette\\Application\\UI\\Form -> Nette\\Application\\UI\\Form,Nette\\ComponentModel\\IComponent happens',
		// A join of a closed project's subclasses with a branch of a class the tree does not know: the read is any component.
		'Unit/Forms/Component/Fixtures/DumpTypeSubclassClosed/MAbstractFactoryRead.php:267:form' => 'Nette\\ComponentModel\\IComponent -> Nette\\Application\\UI\\Form,Nette\\ComponentModel\\IComponent happens',
		'Unit/Forms/Component/Fixtures/DumpTypeSubclassClosed/MAbstractFactoryRead.php:268:form' => 'Nette\\ComponentModel\\IComponent -> Nette\\Application\\UI\\Form,Nette\\ComponentModel\\IComponent happens',
		'Unit/Forms/Component/Fixtures/DumpTypeSubclassClosed/MAbstractFactoryRead.php:269:form' => 'Nette\\ComponentModel\\IComponent -> Nette\\Application\\UI\\Form,Nette\\ComponentModel\\IComponent happens',
		// A join of a form and a container of a class the tree knows: the read is their common class.
		'Unit/Forms/Component/Fixtures/DumpTypeSubclassClosed/MAbstractFactoryRead.php:320:form' => 'Nette\\ComponentModel\\Container -> Nette\\Application\\UI\\Form,Nette\\ComponentModel\\Container happens',
		// A field only the form of one subclass of a closed project has: the Forms join types it, the tree knows it only as
		// possibly there.
		'Unit/Forms/Component/Fixtures/DumpTypeSubclassClosed/MBaseAdds.php:100:any-abstractForm-first' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpTypeSubclassOpen/MBaseAdds.php:100:any-abstractForm-first' => 'TextInput ->  maybe',
		// Forms of a class and its subclass the factories of a closed project's subclasses return: the Forms join answers
		// the common class, the tree each class.
		'Unit/Forms/Component/Fixtures/RendererClosed/RendererClosedJoins.php:69:form' => 'Nette\\Application\\UI\\Form -> Nette\\Application\\UI\\Form,~Unit\\Forms\\Component\\Fixtures\\RendererClosed\\RendererClosedOverridingForm happens',
		// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	];

	/**
	 * @dataProvider dataProjectTypes
	 */
	public function testTheTypesComeFromTheTreeButForTheListedReads(string $projectType): void
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('The differences are pinned for the primary dependency profile.');
		}

		$root = dirname(__DIR__, 3);
		$files = [];
		foreach (Finder::findFiles('*.php')->from($root)->exclude('Corpus', 'AbsentSymbols') as $file) {
			$path = (string) $file;
			if (
				strpos($path, '/Tree/Parity/') === false
				&& preg_match('~\$this\[[\'"]|\$this->getComponent\(~', FileSystem::read($path)) === 1
			) {
				$files[] = $path;
			}
		}

		sort($files);
		$isolated = IsolatedPhpstanConfig::create(
			__DIR__ . '/Parity/parity.neon',
			[],
			null,
			['projectType' => $projectType],
		);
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
		$expected = ($projectType === 'closed' ? self::CLOSED_DIFFERENCES : []) + self::DIFFERENCES;
		ksort($expected);
		self::assertSame($expected, $differences);
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function dataProjectTypes(): iterable
	{
		yield 'open' => ['open'];
		yield 'closed' => ['closed'];
	}

	private static function short(string $classes): string
	{
		return str_replace([self::PREFIX, 'Nette\\Forms\\Controls\\'], ['~', ''], $classes);
	}

}
