<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Integration\Component\Tree\Narrowing\ComponentReadTypeRule;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_keys;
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

// Every read of a literal child of a container in the fixtures, typed with the component tree and without it: the tree
// only narrows what the rest of the analysis gives, so every difference is listed here and each is a narrowing, or the
// null of a non-throwing read decided by the tree's presence.
final class ComponentReadNarrowingTest extends BaseTestCase
{

	private const PREFIX = 'Tests\\OriPhpstan\\Nette\\';

	private const NARROWINGS = [
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		// A child the constructor adds, on every path or on some.
		'Doubles/Component/Existence/CaughtReadPresenter.php:31:648-667' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:36:744-777' => 'Nette\\ComponentModel\\IComponent -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:41:849-879' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:46:930-949' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:56:1054-1073' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:62:1153-1172' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:72:1305-1324' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:77:1377-1396' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:82:1454-1473' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:90:1580-1599' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:95:1650-1669' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/ExistencePresenter.php:27:580-593' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/ExistencePresenter.php:28:609-628' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/LocalNamePresenter.php:37:813-827' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/LocalNamePresenter.php:38:843-861' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/LocalNamePresenter.php:39:877-890' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/LocalNamePresenter.php:40:906-920' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/LocalNamePresenter.php:41:936-950' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/LocalNamePresenter.php:42:966-979' => 'mixed~null -> Nette\\Application\\UI\\Control',
		// A non-throwing read is null where the tree's presence may miss the child (a capitalised name no factory answers),
		// not null where it holds it on every path.
		'Integration/Component/Tree/ComponentTreeRuntimeParityTest.php:195:6844-6883' => '~Integration\\Component\\Tree\\Fixtures\\TreeProbeChild -> ~Integration\\Component\\Tree\\Fixtures\\TreeProbeChild|null',
		'Integration/Component/Tree/Fixtures/TreeOwner.php:18:367-383' => 'Nette\\ComponentModel\\IComponent -> ~Integration\\Component\\Tree\\Fixtures\\TreeLeaf',
		'Unit/Forms/Component/Fixtures/DumpType/GetComponentPresence.php:52:1210-1245' => 'Nette\\ComponentModel\\IComponent|null -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\PresenceLeaf',
		'Unit/Forms/Component/Fixtures/DumpType/GetComponentPresence.php:53:1341-1379' => 'Nette\\ComponentModel\\IComponent|null -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\PresenceLeaf|null',
		'Unit/Forms/Component/Fixtures/DumpType/MCallbackInvocationTiming.php:105:3358-3387' => 'Nette\\ComponentModel\\IComponent -> TextInput',
		'Unit/Forms/Component/Fixtures/DumpType/MGenericFactoryLazyReadOpens.php:22:709-742' => 'Nette\\ComponentModel\\IComponent|null -> TextInput|null',
		'Unit/Forms/Component/Fixtures/DumpType/TreeMagicFactoryProperty.php:118:5076-5090' => 'Nette\\Application\\UI\\Control -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\MagicFactoryWidget',
		'Unit/Forms/Component/Fixtures/DumpType/TreeMagicFactoryProperty.php:118:5076-5098' => 'mixed~null -> ~Doubles\\Forms\\Form\\ApplicationForm',
		'Unit/Forms/Component/Fixtures/DumpType/TreeMagicFactoryProperty.php:118:5076-5106' => 'mixed -> SelectBox',
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypedChildren.php:88:2149-2165' => 'Nette\\Application\\UI\\Control -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\TreeTypedLeaf|~Unit\\Forms\\Component\\Fixtures\\DumpType\\TreeTypedOtherLeaf',
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypedChildren.php:91:2506-2524' => 'Nette\\Forms\\Form{application?: string, raw?: string} -> ~Doubles\\Forms\\Form\\ApplicationForm{application?: string, raw?: string}|~Doubles\\Forms\\Form\\RawForm{application?: string, raw?: string}',
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypedChildren.php:92:2725-2743' => 'Nette\\Forms\\Form{application?: string, raw?: string} -> ~Doubles\\Forms\\Form\\ApplicationForm{application?: string, raw?: string}|~Doubles\\Forms\\Form\\RawForm{application?: string, raw?: string}',
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypedChildren.php:93:2802-2816' => 'Nette\\Application\\UI\\Control -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\TreeTypedLeaf|~Unit\\Forms\\Component\\Fixtures\\DumpType\\TreeTypedOtherLeaf',
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypesOnlyNarrow.php:78:1792-1806' => 'Nette\\Application\\UI\\Control -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\OnlyNarrowWidget',
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypesOnlyNarrow.php:78:1792-1814' => 'mixed~null -> ~Doubles\\Forms\\Form\\ApplicationForm',
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypesOnlyNarrow.php:78:1792-1822' => 'mixed -> SelectBox',
		'Unit/Forms/Component/Fixtures/DumpType/TwoHopResolvesThroughDeclaredClasses.php:83:1601-1635' => 'Nette\\ComponentModel\\IComponent -> HiddenField',
		'Unit/Forms/Component/Fixtures/TypeInference/G11ComponentPathEquivalenceType.php:67:3271-3288' => 'Nette\\ComponentModel\\IComponent -> Nette\\Forms\\Container',
		'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:154:4426-4446' => 'Nette\\ComponentModel\\IComponent -> Nette\\Forms\\Container',
		'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:197:6047-6061' => 'Nette\\ComponentModel\\IComponent -> Nette\\Forms\\Container',
		'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:222:7044-7067' => 'Nette\\ComponentModel\\IComponent -> Nette\\Forms\\Container',
		'Unit/Forms/Inference/Fixtures/Rule/ExistenceCheck.php:234:7507-7530' => 'Nette\\ComponentModel\\IComponent -> Nette\\Forms\\Container',
		// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	];

	public function testTheTreeOnlyNarrowsTheTypeOfARead(): void
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('The narrowings are pinned for the primary dependency profile.');
		}

		$root = dirname(__DIR__, 3);
		$files = [];
		foreach (Finder::findFiles('*.php')->from($root)->exclude('Corpus') as $file) {
			$path = (string) $file;
			if (
				strpos($path, '/Tree/Parity/') === false
				&& strpos($path, '/Tree/Narrowing/') === false
				&& preg_match('~\$this\[[\'"]|->getComponent\(~', FileSystem::read($path)) === 1
			) {
				$files[] = $path;
			}
		}

		sort($files);
		$with = self::types($root, $files, __DIR__ . '/Narrowing/narrowing.neon');
		$without = self::types($root, $files, __DIR__ . '/Narrowing/narrowing-off.neon');
		self::assertNotSame([], $with);
		self::assertSame(array_keys($without), array_keys($with));

		$narrowings = [];
		foreach ($with as $key => $type) {
			if ($type !== $without[$key]) {
				$narrowings[$key] = self::short($without[$key]) . ' -> ' . self::short($type);
			}
		}

		foreach ($narrowings as $key => $narrowing) {
			self::assertNotContains(
				explode(' -> ', $narrowing)[1],
				['Nette\\ComponentModel\\IComponent', 'Nette\\ComponentModel\\IComponent|null'],
				$key . ': the generic component type is no narrowing',
			);
		}

		self::assertSame(self::NARROWINGS, $narrowings);
	}

	/**
	 * @param list<string> $files
	 * @return array<string, string>
	 */
	private static function types(string $root, array $files, string $config): array
	{
		$isolated = IsolatedPhpstanConfig::create($config);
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
			'~^(?<file>.+?\.php):(?<line>\d+):' . ComponentReadTypeRule::PREFIX . '\|(?<pos>\d+-\d+)\|(?<type>.*?)(?: \[identifier=[^\]]+\])?$~m',
			$out,
			$matches,
			PREG_SET_ORDER,
		);
		self::assertNotSame([], $matches, $out);

		$types = [];
		foreach ($matches as $match) {
			$types[substr(
				$match['file'],
				strlen($root) + 1,
			) . ':' . $match['line'] . ':' . $match['pos']] = $match['type'];
		}

		ksort($types);

		return $types;
	}

	private static function short(string $type): string
	{
		return str_replace([self::PREFIX, 'Nette\\Forms\\Controls\\'], ['~', ''], $type);
	}

}
