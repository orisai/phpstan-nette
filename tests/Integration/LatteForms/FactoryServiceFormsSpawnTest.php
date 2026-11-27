<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Integration\Forms\Narrowing\TracedAskCountRule;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_diff;
use function array_values;
use function dirname;
use function getmypid;
use function glob;
use function ksort;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function sort;
use function str_replace;
use function sys_get_temp_dir;
use function uniqid;
use const PHP_BINARY;
use const PREG_SET_ORDER;

// Forms a factory service creates (`$this->formFactory->createForm()`, the service held in a private property of an
// abstract base), built in the base with containers and an abstract hook the final subclasses implement, rendered by each
// subclass's template; a form built behind a magic property, a builder chain and a container of dynamic names. The
// template reads of the names the builders certainly add are certain and typed with their control classes, with the
// traced shapes and without them, and the pairing in the coordinator asks the trace once per paired form and computes
// nothing on a second run.
final class FactoryServiceFormsSpawnTest extends BaseTestCase
{

	private const FIXTURES = 'tests/Integration/LatteForms/Fixtures/FactoryService';

	private const PREFIX = 'Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService\\';

	private const COMMON = [
		'AgreementControl.latte:3 Dumped type: Nette\Forms\Controls\TextInput',
		'AgreementControl.latte:4 Dumped type: Nette\Forms\Container{street: string, city: string}',
		'AgreementControl.latte:5 Dumped type: Nette\Forms\Controls\TextInput',
		'AgreementControl.latte:6 Dumped type: Nette\Forms\Controls\RadioList',
		'ContractControl.latte:3 Dumped type: Nette\Forms\Controls\TextInput',
		'ContractControl.latte:4 Dumped type: Nette\Forms\Controls\TextInput',
		'FilterControl.latte:3 Form component \'filter\' in isset() always exists.',
		'ProfileControl.latte:5 Form component \'gdpr\' in isset() always exists.',
		'UploadControl.latte:12 Control \'nope\' does not exist on form \'form\' (~UploadControl).',
		'UploadControl.latte:13 Form component \'cancel\' may not exist.',
		'UploadControl.latte:2 Dumped type: Nette\Forms\Controls\TextInput',
		'UploadControl.latte:3 Dumped type: Nette\Forms\Controls\UploadControl',
	];

	// The old engine does not read the container a generated factory creates and the hook writes as an element.
	private const OLD_ENGINE_ONLY = [
		'ContractControl.latte:15 Form component \'number\' may not exist.',
		'ContractControl.latte:3 Form component \'number\' may not exist.',
	];

	private const ASKED = [
		self::PREFIX . 'AgreementControl::form' => 1,
		self::PREFIX . 'ContractControl::form' => 1,
		self::PREFIX . 'FilterControl::reservationsForm' => 1,
		self::PREFIX . 'ProfileControl::profileForm' => 1,
		self::PREFIX . 'UploadControl::form' => 1,
	];

	public function testTheReadsOfTheNamesTheBuildersAddAreCertainAndTyped(): void
	{
		[$traced] = self::analyse(true);
		[$indexed] = self::analyse(false);

		$expected = self::COMMON;
		sort($expected);
		self::assertSame($expected, $traced);

		$expected = [...self::COMMON, ...self::OLD_ENGINE_ONLY];
		sort($expected);
		self::assertSame($expected, $indexed);
		self::assertSame([], array_values(array_diff($traced, $indexed)), 'a template finding only the trace gives');
	}

	public function testThePairingAsksTheTraceOncePerPairedFormAndComputesNothingOnASecondRun(): void
	{
		[, $asked, $computed] = self::analyse(true, 2);
		self::assertSame(self::ASKED, $asked);
		self::assertSame([0, 0], $computed);
	}

	/**
	 * @return array{list<string>, array<string, int>, list<int>}
	 */
	private static function analyse(bool $traced, int $runs = 1): array
	{
		$root = dirname(__DIR__, 3);
		$templates = [];
		$found = glob($root . '/' . self::FIXTURES . '/*.latte');
		foreach ($found === false ? [] : $found as $template) {
			$templates[] = str_replace($root . '/', '', $template);
		}

		$tmpDir = sys_get_temp_dir() . '/factory-service-' . getmypid() . '-' . uniqid('', true);
		$store = $tmpDir . '/discovery';
		DiscoveryStore::bootstrap($store, $templates);
		$computed = [];
		$out = '';
		try {
			for ($run = 0; $run < 1 + $runs; $run++) {
				$isolated = LattePhpstanConfig::create(
					__DIR__ . '/Fixtures/factory-service.neon',
					[$root . '/' . self::FIXTURES],
					$tmpDir,
					[
						'orisai.nette.latte.discovery.storePath' => $store,
						'orisai.nette.latte.firstPartyPaths' => [$root . '/' . self::FIXTURES],
						'orisai.nette.forms.internals.tracedShapes' => $traced,
						'parallel.jobSize' => 2,
						'parallel.maximumNumberOfProcesses' => 2,
						'parallel.minimumNumberOfJobsPerProcess' => 1,
					],
				);
				$process = new Process(
					[
						PHP_BINARY,
						$root . '/' . VendorDirectory::name() . '/bin/phpstan',
						'analyse',
						'--no-progress',
						'--error-format=raw',
						'-c',
						$isolated->getConfigPath(),
					],
					$root,
				);
				$process->setTimeout(600.0);
				$process->run();
				$out = $process->getOutput() . $process->getErrorOutput();
				if ($run > 0) {
					$computed[] = preg_match(
						'~' . TracedAskCountRule::COMPUTED . '\|(?<count>\d+)~',
						$out,
						$match,
					) === 1
						? (int) $match['count']
						: -1;
				}
			}
		} finally {
			FileSystem::delete($tmpDir);
		}

		$prefix = preg_quote($root . '/' . self::FIXTURES . '/', '~');
		preg_match_all(
			'~^' . $prefix . '(?<file>[^/]+\.latte):(?<line>\d+):(?<message>.*)$~m',
			$out,
			$matches,
			PREG_SET_ORDER,
		);
		$findings = [];
		foreach ($matches as $match) {
			$findings[] = $match['file'] . ':' . $match['line'] . ' ' . str_replace(
				self::PREFIX,
				'~',
				$match['message'],
			);
		}

		sort($findings);
		preg_match_all(
			'~' . TracedAskCountRule::PREFIX . '\|(?<key>[^|]+)\|(?<count>\d+)~',
			$out,
			$matches,
			PREG_SET_ORDER,
		);
		$asked = [];
		foreach ($matches as $match) {
			$asked[$match['key']] = (int) $match['count'];
		}

		ksort($asked);

		return [$findings === [] ? [$out] : $findings, $asked, $computed];
	}

}
