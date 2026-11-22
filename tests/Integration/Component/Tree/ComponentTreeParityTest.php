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

// Every read of a literal child path of `$this` in the fixtures of the suite: the type the analysis gives it today (the
// Forms resolvers and phpstan-nette) against the class the component tree answers, read in one analysis of the
// fixtures by ComponentTreeParityRule. A read both leave unknown, or answer alike, is no difference.
final class ComponentTreeParityTest extends BaseTestCase
{

	private const PREFIX = 'Tests\\OriPhpstan\\Nette\\';

	private const DIFFERENCES = [
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		// The tree names the concrete replicator class the factory creates; the Forms index names the catalog's class.
		'Unit/Forms/Component/Fixtures/DumpType/ContainerRefDynamicReassignMirror.php:32:form-monitored_areas-areas' => 'Kdyby\\Replicator\\Container -> ~Doubles\\Forms\\Form\\CustomReplicatorContainer happens',
		'Unit/Forms/Component/Fixtures/ReplicatorRows/Kdyby2/ReplicatorNestedInPlainContainerResolves.php:26:form-outer-rep' => 'Kdyby\\Replicator\\Container -> ~Doubles\\Forms\\Form\\CustomReplicatorContainer happens',
		'Unit/Forms/Component/Fixtures/ReplicatorRows/Kdyby2/ReplicatorNestedInPlainContainerResolves.php:27:form-outer-rep' => 'Kdyby\\Replicator\\Container -> ~Doubles\\Forms\\Form\\CustomReplicatorContainer happens',
		'Unit/Forms/Component/Fixtures/ReplicatorRows/Kdyby3/ReplicatorNestedInPlainContainerResolves.php:26:form-outer-rep' => 'Kdyby\\Replicator\\Container -> ~Doubles\\Forms\\Form\\CustomReplicatorContainer happens',
		'Unit/Forms/Component/Fixtures/ReplicatorRows/Kdyby3/ReplicatorNestedInPlainContainerResolves.php:27:form-outer-rep' => 'Kdyby\\Replicator\\Container -> ~Doubles\\Forms\\Form\\CustomReplicatorContainer happens',

		// The tree follows the bodies the old resolvers give up on: a child the constructor assigns, an untyped add helper, a
		// callable invoked in the factory, a child of a child's child read through the classes the factories declare.
		'Integration/Component/Tree/Fixtures/TreeOwner.php:18:assigned' => 'Nette\\ComponentModel\\IComponent -> ~Integration\\Component\\Tree\\Fixtures\\TreeLeaf happens',
		'Unit/Forms/Component/Fixtures/DumpType/CtUntypedAddHelperResolvesFromBody.php:84:form-arms' => 'mixed -> TextArea,TextInput happens',
		'Unit/Forms/Component/Fixtures/DumpType/CtUntypedAddHelperResolvesFromBody.php:85:form-opaque' => 'mixed -> TextInput happens',
		'Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:104:later-viaLater' => 'mixed -> TextInput maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:105:unknown-viaUnknown' => 'Nette\\ComponentModel\\IComponent -> TextInput maybe',
		'Unit/Forms/Component/Fixtures/DumpType/TwoHopStaysIComponent.php:83:inner-sub-form-id' => 'Nette\\ComponentModel\\IComponent -> HiddenField happens',
		'Unit/Forms/Component/Fixtures/DumpTypePhp84/FirstClassCallableImmediateInvoke.php:28:form-firstClass' => 'Nette\\ComponentModel\\IComponent -> TextInput happens',

		// The tree does not follow a form created by code it does not read (a generated factory's create()) or by an object
		// it does not follow (a builder held in a property): the Forms shape knows the children added to it.
		'Unit/Forms/Component/Fixtures/DumpType/ClassComponentFactoryResolves.php:36:edit-email' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/CrossControlNestedFormFieldResolves.php:52:child-form-id' => 'HiddenField ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MBuilderChainReturnResolves.php:43:form-builderField' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MFactoryCallReturnResolves.php:34:form-fromFactory' => 'TextInput ->  maybe',
		'Unit/Forms/Component/Fixtures/DumpType/MSelfChainReturnResolves.php:61:form-profileField' => 'TextInput ->  maybe',
		'Unit/Forms/Index/Fixtures/OffsetOrder/OffsetOrderInner.php:16:form-field' => 'TextInput ->  maybe',
		'Unit/Forms/Index/Fixtures/OffsetOrder/OffsetOrderOuter.php:15:inner-form-field' => 'TextInput ->  maybe',
		// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	];
	// phpcs:enable

	public function testTheTreeAgreesWithTodaysTypesButForTheListedDifferences(): void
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

		$expected = self::DIFFERENCES;
		ksort($expected);
		ksort($differences);
		self::assertSame($expected, $differences);
	}

	private static function short(string $classes): string
	{
		return str_replace([self::PREFIX, 'Nette\\Forms\\Controls\\'], ['~', ''], $classes);
	}

}
