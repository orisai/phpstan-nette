<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\FirstPartyPaths;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\ConditionalCertaintyPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\DiscoveryVendorPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingBaseTemplateReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingChildTemplateReplica;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Pairing\Fixtures\App\PairingNarrowerDeclarationPresenter;
use function dirname;
use function str_replace;
use function usort;
use const PHP_BINARY;

/**
 * The debug dump functions in spawned runs, asserted on the JSON output.
 *
 * @group latte2
 */
final class LatteDebugDumpIntegrationTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	public function testDumpIncludersReportsExactZeroEdgeTextForAFileWithNoIncomingEdges(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';

		try {
			FileSystem::write(
				$srcDir . '/lonely.latte',
				"{do \\OriPhpstan\\Nette\\Latte\\Testing\\dumpLatteIncluders()}\nHello.\n",
			);

			$messages = $this->dumpMessages($projectRoot, $srcDir, $scratch . '/pstmp');

			self::assertCount(1, $messages);
			self::assertSame('orisai.nette.latte.debugDump', $messages[0]['identifier']);
			self::assertFalse($messages[0]['ignorable'], 'a leftover dump call must never be baselineable');
			self::assertSame(1, $messages[0]['line']);
			self::assertSame(
				'no incoming Latte edges (convention-wired? PHP-side wiring is invisible until phase 3)',
				$messages[0]['message'],
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * The unqualified {do dumpLatteIncluders()} a user types reaches the rule through the real compiler and pipeline.
	 */
	public function testDumpIncludersFiresForTheBareUnqualifiedFormAUserActuallyTypes(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';

		try {
			FileSystem::write($srcDir . '/lonely.latte', "{do dumpLatteIncluders()}\nHello.\n");

			$messages = $this->dumpMessages($projectRoot, $srcDir, $scratch . '/pstmp');

			self::assertCount(1, $messages);
			self::assertSame(
				'no incoming Latte edges (convention-wired? PHP-side wiring is invisible until phase 3)',
				$messages[0]['message'],
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	public function testDumpIncludersListsEachIncomingEdgeWithItsIncluderContextCount(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';
		$relSrc = str_replace($projectRoot . '/', '', $srcDir);

		try {
			FileSystem::write($srcDir . '/includer.latte', "{include 'included.latte'}\n");
			FileSystem::write(
				$srcDir . '/included.latte',
				"{do \\OriPhpstan\\Nette\\Latte\\Testing\\dumpLatteIncluders()}\nHello.\n",
			);

			$messages = $this->dumpMessages($projectRoot, $srcDir, $scratch . '/pstmp');

			self::assertCount(1, $messages);
			self::assertSame("$relSrc/includer.latte:1 (include) - 1 context(s)", $messages[0]['message']);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * Two includers passing $x of different classes into one target: one error per context clone, each with the same
	 * union summary.
	 */
	public function testDumpVarOriginReportsOneErrorPerContextPlusAUnionSummary(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';
		$relSrc = str_replace($projectRoot . '/', '', $srcDir);

		try {
			FileSystem::write(
				$srcDir . '/includer-a.latte',
				"{varType Exception \$x}\n{include 'target.latte', x => \$x}\n",
			);
			FileSystem::write(
				$srcDir . '/includer-b.latte',
				"{varType RuntimeException \$x}\n{include 'target.latte', x => \$x}\n",
			);
			FileSystem::write(
				$srcDir . '/target.latte',
				"{do \\OriPhpstan\\Nette\\Latte\\Testing\\dumpLatteVarOrigin(\$x)}\nHello.\n",
			);

			$messages = $this->dumpMessages($projectRoot, $srcDir, $scratch . '/pstmp');

			usort($messages, static fn (array $a, array $b): int => $a['message'] <=> $b['message']);

			self::assertCount(2, $messages);
			self::assertSame(
				"\$x: Exception\nchain: $relSrc/includer-a.latte\n"
				. "provenance: arg:$relSrc/includer-a.latte#2\n"
				. 'union: RuntimeException|Exception across 2 contexts',
				$messages[0]['message'],
			);
			self::assertSame(
				"\$x: RuntimeException\nchain: $relSrc/includer-b.latte\n"
				. "provenance: arg:$relSrc/includer-b.latte#2\n"
				. 'union: RuntimeException|Exception across 2 contexts',
				$messages[1]['message'],
			);
			self::assertSame('orisai.nette.latte.debugDump', $messages[0]['identifier']);
			self::assertFalse($messages[0]['ignorable']);
			self::assertFalse($messages[1]['ignorable']);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * dumpLatteRenderFacts through the real compiler and service graph: the ::class argument resolves and the paths are
	 * project-relative.
	 */
	public function testDumpRenderFactsListsFactsByDomainForAFixtureClass(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';
		$fixtureRel = 'tests/Unit/Latte/Bridge/Fixtures/App/ConditionalCertaintyPresenter.php';
		$fqcn = ConditionalCertaintyPresenter::class;

		try {
			FileSystem::write(
				$srcDir . '/facts.latte',
				"{do \\OriPhpstan\\Nette\\Latte\\Testing\\dumpLatteRenderFacts(\\$fqcn::class)}\nHello.\n",
			);

			$messages = $this->dumpMessages(
				$projectRoot,
				$srcDir,
				$scratch . '/pstmp',
				[],
				[$projectRoot . '/tests/Unit/Latte/Bridge/Fixtures/App'],
			);

			self::assertCount(1, $messages);
			self::assertSame('orisai.nette.latte.debugDump', $messages[0]['identifier']);
			self::assertFalse($messages[0]['ignorable']);
			self::assertSame(
				"class: $fqcn"
				. "\ntemplate class: Nette\\Application\\UI\\Template (templateFloor, happens)"
				. "\nassignments:"
				. "\n\$definite: 'x' (happens) @ $fixtureRel:19"
				. "\n\$maybe: 'y' (maybe) @ $fixtureRel:22"
				. "\nsetFile targets: (none)"
				. "\nrender sites: (none)",
				$messages[0]['message'],
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/** dumpLattePairing through the real service graph renders the verdict as the in-process tests do. */
	public function testDumpPairingRendersTheVerdictForAFixtureClass(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';
		$fqcn = PairingNarrowerDeclarationPresenter::class;
		$child = PairingChildTemplateReplica::class;
		$base = PairingBaseTemplateReplica::class;

		try {
			FileSystem::write(
				$srcDir . '/pairing.latte',
				"{do \\OriPhpstan\\Nette\\Latte\\Testing\\dumpLattePairing(\\$fqcn::class)}\nHello.\n",
			);

			$messages = $this->dumpMessages(
				$projectRoot,
				$srcDir,
				$scratch . '/pstmp',
				[],
				[$projectRoot . '/tests/Unit/Latte/Bridge/Pairing/Fixtures/App'],
			);

			self::assertCount(1, $messages);
			self::assertSame('orisai.nette.latte.debugDump', $messages[0]['identifier']);
			self::assertFalse($messages[0]['ignorable']);
			self::assertSame(
				"class: $fqcn"
				. "\nprimary: $base (new, happens)"
				. "\ncandidates:"
				. "\n$child (phpdoc, happens)"
				. "\n$child (genericBinding, happens)"
				. "\n$base (new, happens) @ 13"
				. "\nsite pairings: (none)"
				. "\nconflicts:"
				. "\n$child (phpdoc, genericBinding) vs $base (new)"
				. "\nopaques: (none)",
				$messages[0]['message'],
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * dumpLatteDiscovery through the real service graph renders views, candidates and the layout walk project-relative.
	 */
	public function testDumpDiscoveryRendersTheViewCandidatesForAFixturePresenter(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';
		$fixtureDir = 'tests/Unit/Latte/Bridge/Fixtures';
		$fqcn = DiscoveryVendorPresenter::class;

		try {
			FileSystem::write(
				$srcDir . '/discovery.latte',
				"{do \\OriPhpstan\\Nette\\Latte\\Testing\\dumpLatteDiscovery(\\$fqcn::class)}\nHello.\n",
			);

			$messages = $this->dumpMessages(
				$projectRoot,
				$srcDir,
				$scratch . '/pstmp',
				[
					'orisai.nette.latte.templateFactoryContainerLoader' => $projectRoot . '/' . $fixtureDir
						. '/presenter-mapping-container-loader.php',
				],
				[$projectRoot . '/' . $fixtureDir . '/App'],
			);

			self::assertCount(1, $messages);
			self::assertSame('orisai.nette.latte.debugDump', $messages[0]['identifier']);
			self::assertFalse($messages[0]['ignorable']);
			self::assertSame(
				"class: $fqcn"
				. "\nopen view set: no"
				. "\nviews:"
				. "\ndefault (happens) @ $fixtureDir/App/DiscoveryVendorPresenter.php:10 from actionDefault"
				. "\ndetail (happens) @ $fixtureDir/App/DiscoveryVendorPresenter.php:14 from renderDetail"
				. "\nview candidates:"
				. "\ndefault:"
				. "\n$fixtureDir/App/templates/DiscoveryVendor/default.latte (formula, exists, chosen)"
				. "\n$fixtureDir/App/templates/DiscoveryVendor.default.latte (formula, missing)"
				. "\ndetail:"
				. "\n$fixtureDir/App/templates/DiscoveryVendor/detail.latte (formula, missing)"
				. "\n$fixtureDir/App/templates/DiscoveryVendor.detail.latte (formula, missing)"
				. "\nlayout candidates:"
				. "\n$fixtureDir/App/templates/DiscoveryVendor/@layout.latte (layout, missing)"
				. "\n$fixtureDir/App/templates/DiscoveryVendor.@layout.latte (layout, missing)"
				. "\n$fixtureDir/App/templates/@layout.latte (layout, missing)"
				. "\n$fixtureDir/templates/@layout.latte (layout, missing)"
				. "\nopaques: (none)"
				. "\nineffective mutations: (none)",
				$messages[0]['message'],
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/** A leftover dump call is non-ignorable: the spawn exits non-zero. */
	public function testLeftoverDumpCallFailsTheAnalysisNonIgnorably(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';

		try {
			FileSystem::write(
				$srcDir . '/leftover.latte',
				"{do \\OriPhpstan\\Nette\\Latte\\Testing\\dumpLatteIncluders()}\nHello.\n",
			);

			$isolated = LattePhpstanConfig::create(self::REAL_CONFIG_PATH, [$srcDir], $scratch . '/pstmp');
			$process = new Process(
				[
					PHP_BINARY,
					$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'--no-progress',
					'--level=8',
					'--error-format=raw',
					'-c',
					$isolated->getConfigPath(),
				],
				$projectRoot,
			);
			$process->run();

			self::assertNotSame(
				0,
				$process->getExitCode(),
				'a leftover dump call must fail the gate: ' . $process->getOutput() . $process->getErrorOutput(),
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * @param array<string, bool|int|string|list<string>> $extraParameters
	 * @param list<string>|null $firstPartyPaths
	 * @return list<array{message: string, line: int, ignorable: bool, identifier: string}>
	 */
	private function dumpMessages(
		string $projectRoot,
		string $srcDir,
		string $tmpDir,
		array $extraParameters = [],
		?array $firstPartyPaths = null
	): array
	{
		$isolated = LattePhpstanConfig::create(
			self::REAL_CONFIG_PATH,
			[$srcDir],
			$tmpDir,
			$extraParameters,
			[],
			$firstPartyPaths === null ? [] : FirstPartyPaths::services($firstPartyPaths),
		);

		try {
			$process = new Process(
				[
					PHP_BINARY,
					$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
					'--no-progress',
					'--level=8',
					'--error-format=json',
					'-c',
					$isolated->getConfigPath(),
				],
				$projectRoot,
			);
			$process->run();

			/** @var array{files: array<string, array{messages: list<array{message: string, line: int, ignorable: bool, identifier: string}>}>} $decoded */
			$decoded = Json::decode($process->getOutput(), Json::FORCE_ARRAY);

			$messages = [];
			foreach ($decoded['files'] as $fileMessages) {
				foreach ($fileMessages['messages'] as $message) {
					if ($message['identifier'] !== 'orisai.nette.latte.debugDump') {
						continue;
					}

					$messages[] = $message;
				}
			}

			return $messages;
		} finally {
			$isolated->cleanup();
		}
	}

	private function createScratchDir(): string
	{
		$dir = TempDirectory::inProject('latte-debug-dump-integration-test');
		FileSystem::createDir($dir);

		return $dir;
	}

}
