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

/**
 * Every read of a literal child in the fixtures, typed with the component tree and without it: each listed difference
 * is a narrowing or a presence-decided null.
 */
final class ComponentReadNarrowingTest extends BaseTestCase
{

	private const PREFIX = 'Tests\\OriPhpstan\\Nette\\';

	private const NARROWINGS = [
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		// A component declared by its abstract base, created as one of the base's subclasses.
		'Benchmark/Outside/ListPresenter.php:20:421-433' => self::EVERY_LIST,
		'Benchmark/Outside/ListPresenter.php:21:495-507' => self::EVERY_LIST,
		'Benchmark/Outside/ListPresenter.php:26:593-605' => self::EVERY_LIST,
		'Benchmark/Outside/ListPresenter.php:27:656-668' => self::EVERY_LIST,
		'Benchmark/Outside/ListPresenter.php:28:730-742' => self::EVERY_LIST,
		// A child a check holds in the branch it is entered on, and one the constructor adds on some paths.
		'Doubles/Component/Access/App/ClosedPresenter.php:20:520-541' => 'mixed -> Nette\\Application\\UI\\Form{note?: string, mine?: string}',
		'Doubles/Component/Access/App/ClosedPresenter.php:20:520-550' => 'mixed -> *ERROR*',
		'Doubles/Component/Access/App/ClosedPresenter.php:21:573-586'
			=> 'array{form: mixed}|(ArrayAccess&Nette\\ComponentModel\\IComponent&hasOffsetValue(\'form\', mixed)) -> ~Doubles\\Component\\Access\\App\\OrderControl&hasOffsetValue(\'form\', mixed)',
		'Doubles/Component/Access/App/ClosedPresenter.php:21:573-594' => 'mixed -> Nette\\Application\\UI\\Form',
		'Doubles/Component/Access/App/ClosedPresenter.php:22:643-656'
			=> 'array{form: mixed}|(ArrayAccess&Nette\\ComponentModel\\IComponent&hasOffsetValue(\'form\', mixed)) -> ~Doubles\\Component\\Access\\App\\OrderControl&hasOffsetValue(\'form\', mixed)',
		'Doubles/Component/Access/App/ClosedPresenter.php:22:643-664' => 'mixed -> Nette\\Application\\UI\\Form',
		'Doubles/Component/Access/App/ClosedPresenter.php:22:643-672' => 'mixed -> TextInput',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:13:252-269' => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:16:318-333' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:17:342-357' => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:20:399-435' => 'Nette\\ComponentModel\\IComponent|null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:27:556-571' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:28:587-602' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:29:618-635' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:34:712-729' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:36:759-776' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:42:860-877' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:43:886-903' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:49:982-1020' => 'Nette\\ComponentModel\\IComponent|null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild|null',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:54:1072-1089' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:59:1168-1185' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:60:1217-1234' => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/BranchOutcomesControl.php:61:1241-1258' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/CoalescedReadControl.php:25:608-620' => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/CoalescedReadControl.php:28:658-670' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/CoalescedReadControl.php:28:675-695' => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/CoalescedReadControl.php:30:746-769' => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/CoalescedReadControl.php:33:846-867' => 'Nette\\ComponentModel\\IComponent -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/CoalescedReadControl.php:40:1005-1025' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/CoalescedReadControl.php:41:1041-1064' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/BranchOutcomes/CoalescedReadControl.php:42:1080-1101' => 'mixed~null -> ~Doubles\\Component\\BranchOutcomes\\BranchOutcomesChild',
		'Doubles/Component/Existence/BailOutControl.php:19:343-356' => 'mixed~null -> Nette\\Application\\UI\\Control',
		// A child the constructor adds, on every path or on some.
		'Doubles/Component/Existence/CaughtReadPresenter.php:104:1796-1815' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:31:648-667' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:36:744-777' => 'Nette\\ComponentModel\\IComponent -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:41:849-879' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:46:930-949' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:56:1054-1073' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:62:1153-1172' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:72:1305-1324' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:80:1433-1452' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:88:1555-1574' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/CaughtReadPresenter.php:99:1726-1745' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/ExistencePresenter.php:28:609-628' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/LocalNamePresenter.php:39:877-890' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Existence/LocalNamePresenter.php:40:906-920' => 'mixed~null -> Nette\\Application\\UI\\Control',
		'Doubles/Component/Multiplier/ChecksControl.php:31:811-823' => 'mixed~null -> Nette\\Application\\UI\\Multiplier',
		'Doubles/Component/Multiplier/ChecksControl.php:45:1288-1305'
			=> 'Nette\\Application\\UI\\Control -> ~Doubles\\Component\\Multiplier\\MultiplierRow',
		'Doubles/Component/Multiplier/ChecksControl.php:48:1472-1493'
			=> 'Nette\\Application\\UI\\Control -> ~Doubles\\Component\\Multiplier\\MultiplierRow',
		// A non-throwing read is null where the tree's presence may miss the child (a capitalised name no factory answers),
		// not null where it holds it on every path.
		'Doubles/Component/ReadTwice/ReadingControl.php:22:460-497' => 'Nette\\Application\\UI\\Form -> Nette\\Application\\UI\\Form|null',
		'Doubles/Component/ReadTwice/ReadingControl.php:24:528-565' => 'Nette\\Application\\UI\\Form -> Nette\\Application\\UI\\Form|null',
		'Integration/Component/Tree/ComponentTreeRuntimeParityTest.php:195:6854-6893' => '~Integration\\Component\\Tree\\Fixtures\\TreeProbeChild -> ~Integration\\Component\\Tree\\Fixtures\\TreeProbeChild|null',
		'Integration/Component/Tree/Fixtures/TreeOwner.php:18:367-383' => 'Nette\\ComponentModel\\IComponent -> ~Integration\\Component\\Tree\\Fixtures\\TreeLeaf',
		'Integration/Component/Tree/Fixtures/TreeOwner.php:59:1250-1262' => 'Nette\\Application\\UI\\Component -> ~Integration\\Component\\Tree\\Fixtures\\TreeProbeChild',
		'Unit/Component/ClosedProjectExistence/HelperControl.php:18:354-367' => 'mixed~null -> ~Unit\\Component\\ClosedProjectExistence\\LoneControl',
		'Unit/Component/ClosedProjectExistence/HelperControl.php:25:488-501' => 'Nette\\ComponentModel\\IComponent -> ~Unit\\Component\\ClosedProjectExistence\\LoneControl',
		// A component of the class an override of offsetGet() declares, and its child.
		'Unit/Component/OverriddenReads/ConditionalReadControl.php:32:640-652' => '~Unit\\Component\\OverriddenReads\\InnerControl -> ~Unit\\Component\\OverriddenReads\\HoldingControl',
		'Unit/Component/OverriddenReads/ConditionalReadControl.php:32:640-660' => 'mixed~null -> ~Unit\\Component\\OverriddenReads\\InnerControl',
		'Unit/Component/OverriddenReads/ConditionalReadControl.php:33:676-688' => '~Unit\\Component\\OverriddenReads\\InnerControl -> ~Unit\\Component\\OverriddenReads\\HoldingControl',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:35:678-691' => '~Unit\\Component\\OverriddenReads\\InnerControl -> ~Unit\\Component\\OverriddenReads\\HoldingControl',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:35:678-699' => 'mixed~null -> ~Unit\\Component\\OverriddenReads\\InnerControl',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:36:715-728' => '~Unit\\Component\\OverriddenReads\\InnerControl -> ~Unit\\Component\\OverriddenReads\\HoldingControl',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:37:761-774' => '~Unit\\Component\\OverriddenReads\\InnerControl -> ~Unit\\Component\\OverriddenReads\\HoldingControl',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:38:779-792' => 'mixed~null -> ~Unit\\Component\\OverriddenReads\\InnerControl',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:40:837-852' => 'mixed~null -> ~Unit\\Component\\OverriddenReads\\HoldingControl',
		'Unit/Component/OverriddenReads/DeclaringReadControl.php:40:837-860' => 'mixed -> ~Unit\\Component\\OverriddenReads\\InnerControl',
		'Unit/Forms/Component/Fixtures/DumpType/GetComponentPresence.php:53:1346-1384' => 'Nette\\ComponentModel\\IComponent|null -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\PresenceLeaf|null',
		// A handler's parameter read as the path of the object it was registered on.
		'Unit/Forms/Component/Fixtures/DumpType/HandlerSenderChildren.php:61:1204-1218' => 'mixed~null -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\HandlerSenderOtherLeaf',
		'Unit/Forms/Component/Fixtures/DumpType/HandlerSenderChildren.php:66:1385-1402' => 'mixed~null -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\HandlerSenderLeaf',
		'Unit/Forms/Component/Fixtures/DumpType/HandlerSenderNonFinal.php:40:931-945' => 'mixed~null -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\HandlerSenderNonFinalLeaf',
		// A factory declaring a form beside another class, its body returning the form alone.
		'Unit/Forms/Component/Fixtures/DumpType/MFactoryDeclaredUnionRead.php:115:2195-2207' => 'Nette\\Application\\UI\\Form{}|TextInput -> Nette\\Application\\UI\\Form{}',
		'Unit/Forms/Component/Fixtures/DumpType/MFactoryDeclaredUnionRead.php:144:2737-2748' => 'Nette\\Application\\UI\\Form{}|~Unit\\Forms\\Component\\Fixtures\\DumpType\\MFactoryDeclaredGenericHolder<int> -> Nette\\Application\\UI\\Form{}',
		'Unit/Forms/Component/Fixtures/DumpType/MFactoryDeclaredUnionRead.php:170:3217-3229' => 'Nette\\Application\\UI\\Form{}|TextInput -> Nette\\Application\\UI\\Form{}',
		'Unit/Forms/Component/Fixtures/DumpType/MFactoryDeclaredUnionRead.php:97:1925-1937' => 'Nette\\Application\\UI\\Form{}|TextInput -> Nette\\Application\\UI\\Form{}',
		'Unit/Forms/Component/Fixtures/DumpType/MGenericFactoryLazyReadOpens.php:22:688-721' => 'Nette\\ComponentModel\\IComponent|null -> TextInput|null',
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypedChildren.php:88:2115-2131' => 'Nette\\Application\\UI\\Control -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\TreeTypedLeaf|~Unit\\Forms\\Component\\Fixtures\\DumpType\\TreeTypedOtherLeaf',
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypedChildren.php:91:2470-2488' => 'Nette\\Forms\\Form{application?: string, raw?: string} -> ~Doubles\\Forms\\Form\\AppForm{application?: string, raw?: string}|~Doubles\\Forms\\Form\\RawForm{application?: string, raw?: string}',
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypedChildren.php:92:2681-2699' => 'Nette\\Forms\\Form{application?: string, raw?: string} -> ~Doubles\\Forms\\Form\\AppForm{application?: string, raw?: string}|~Doubles\\Forms\\Form\\RawForm{application?: string, raw?: string}',
		'Unit/Forms/Component/Fixtures/DumpType/TreeTypedChildren.php:93:2758-2772' => 'Nette\\Application\\UI\\Control -> ~Unit\\Forms\\Component\\Fixtures\\DumpType\\TreeTypedLeaf|~Unit\\Forms\\Component\\Fixtures\\DumpType\\TreeTypedOtherLeaf',
		'Unit/Forms/Component/Fixtures/DumpType/TwoHopResolvesThroughDeclaredClasses.php:83:1564-1598' => 'Nette\\ComponentModel\\IComponent -> HiddenField',
		'Unit/Forms/Component/Fixtures/DumpTypePhp84/FactoryDeclaredNativeUnion.php:18:480-491' => 'Nette\\Application\\UI\\Form{}|TextInput -> Nette\\Application\\UI\\Form{}',
		// A factory declaring a nullable return adds the child on some paths only.
		'Unit/Forms/Component/FormCloneVendorTest.php:281:8833-8870' => 'Nette\\Application\\UI\\Form -> Nette\\Application\\UI\\Form|null',
		'Unit/Forms/Component/FormCloneVendorTest.php:286:9015-9045' => 'Nette\\Application\\UI\\Form -> Nette\\Application\\UI\\Form|null',
		// A factory declaring a form beside another class, its body returning the form alone (the subclass's override is
		// read strictly in the suite's open project).
		'Unit/Forms/Inference/Fixtures/ClosedCheckedNames/ClosedOverrideUnion.php:14:323-335' => 'Nette\\Application\\UI\\Form{}|TextInput -> Nette\\Application\\UI\\Form{}',
		'Unit/Forms/Inference/Fixtures/Rule/CheckedNames/CheckedOverrideUnion.php:14:323-335' => 'Nette\\Application\\UI\\Form{}|TextInput -> Nette\\Application\\UI\\Form{}',
		// A child empty() found: PHPStan leaves the falsy values out of mixed, the tree knows the control.
		'Unit/Forms/Inference/Fixtures/Rule/EmptyExistenceCheck.php:63:1754-1775' => 'mixed~(0|0.0|\'\'|\'0\'|array{}|false|null) -> TextInput',
		'Unit/Forms/Inference/Fixtures/Rule/EmptyExistenceCheck.php:70:1855-1876' => 'mixed~(0|0.0|\'\'|\'0\'|array{}|false|null) -> TextInput',
		'Unit/Forms/Inference/Fixtures/Rule/FormCloneGuarded.php:22:405-438' => 'Nette\\Application\\UI\\Form{} -> Nette\\Application\\UI\\Form{}|null',
		// $this in a static closure, which PHPStan types mixed: the tree still reads the children of the enclosing class.
		'Unit/Forms/Inference/Fixtures/Rule/ReadPointEdges.php:29:809-821' => 'mixed -> Nette\\Application\\UI\\Form',
		'Unit/Forms/Inference/Fixtures/Rule/ReadPointEdges.php:29:809-829' => 'mixed -> TextInput',
		// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	];

	private const EVERY_LIST = '~Benchmark\\Outside\\ListControl -> '
		. '~Benchmark\\Outside\\List10Control|~Benchmark\\Outside\\List11Control|~Benchmark\\Outside\\List12Control|'
		. '~Benchmark\\Outside\\List13Control|~Benchmark\\Outside\\List14Control|~Benchmark\\Outside\\List15Control|'
		. '~Benchmark\\Outside\\List16Control|~Benchmark\\Outside\\List17Control|~Benchmark\\Outside\\List18Control|'
		. '~Benchmark\\Outside\\List19Control|~Benchmark\\Outside\\List1Control|~Benchmark\\Outside\\List20Control|'
		. '~Benchmark\\Outside\\List21Control|~Benchmark\\Outside\\List22Control|~Benchmark\\Outside\\List23Control|'
		. '~Benchmark\\Outside\\List24Control|~Benchmark\\Outside\\List2Control|~Benchmark\\Outside\\List3Control|'
		. '~Benchmark\\Outside\\List4Control|~Benchmark\\Outside\\List5Control|~Benchmark\\Outside\\List6Control|'
		. '~Benchmark\\Outside\\List7Control|~Benchmark\\Outside\\List8Control|~Benchmark\\Outside\\List9Control';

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
