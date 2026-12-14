<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Utils\FileSystem;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_values;
use function dirname;
use function explode;
use function implode;
use function sort;
use function str_replace;
use function strpos;
use const PHP_BINARY;
use const SORT_STRING;

/**
 * Two {varType}s anchored on one statement pair with the same declaration in every per-context clone, at one includer
 * and at two.
 *
 * @group latte2
 */
final class VarTypeMatchStabilityTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	/** The two include sites pass different literal types for $v, so their contexts stay distinct clones. */
	private const RUN_TEMPLATE = "hello\n{varType int \$x}{varType string \$x}{var \$x = 1}\n{\$x}{\$v}\n";

	public function testAVarTypeRunAnchoredOnOneStatementReportsTheSameAtOneAndAtTwoIncludeContexts(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';

		try {
			FileSystem::write($srcDir . '/partial.latte', self::RUN_TEMPLATE);
			FileSystem::write($srcDir . '/aSite.latte', "{include 'partial.latte', v: 'a-literal'}\n");

			$oneContext = $this->varTypeFindings($this->spawn($projectRoot, $srcDir, $scratch . '/pstmp-one'));

			FileSystem::write($srcDir . '/bSite.latte', "{include 'partial.latte', v: 5}\n");

			$twoContexts = $this->varTypeFindings($this->spawn($projectRoot, $srcDir, $scratch . '/pstmp-two'));

			self::assertSame(
				$oneContext,
				$twoContexts,
				'the {varType} findings of a template must not depend on how many other templates include it',
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * Two {varType}s each with their own {var} on one line pair one-to-one, so the real conflict is reported once
	 * whatever the includer count.
	 */
	public function testTwoSameLineRedeclarationsStayPairedOneToOneAtBothIncludeCounts(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = $this->createScratchDir();
		$srcDir = $scratch . '/src';

		try {
			FileSystem::write(
				$srcDir . '/partial.latte',
				"hello\n{varType int \$x}{var \$x = 1}{varType string \$x}{var \$x = 2}\n{\$x}{\$v}\n",
			);
			FileSystem::write($srcDir . '/aSite.latte', "{include 'partial.latte', v: 'a-literal'}\n");

			$oneContext = $this->varTypeFindings($this->spawn($projectRoot, $srcDir, $scratch . '/pstmp-one'));

			self::assertSame(
				'src/partial.latte:2:{varType} for $x with type string is not subtype of native type 2.',
				$oneContext,
				"only the SECOND declaration conflicts with its own {var}; the first one must stay silent: $oneContext",
			);

			FileSystem::write($srcDir . '/bSite.latte', "{include 'partial.latte', v: 5}\n");

			self::assertSame(
				$oneContext,
				$this->varTypeFindings($this->spawn($projectRoot, $srcDir, $scratch . '/pstmp-two')),
				'a second include context must not change which declaration each {var} pairs with',
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/** The set of distinct {varType} messages. */
	private function varTypeFindings(string $output): string
	{
		// A set, not a multiset: every clone of latteMain re-emits what its traversal found, so counts scale with the
		// clones.
		$lines = [];
		foreach (explode("\n", $output) as $line) {
			if (strpos($line, '{varType}') !== false) {
				$lines[$line] = $line;
			}
		}

		$lines = array_values($lines);
		sort($lines, SORT_STRING);

		return implode("\n", $lines);
	}

	private function spawn(string $projectRoot, string $srcDir, string $tmpDir): string
	{
		$isolated = LattePhpstanConfig::create(self::REAL_CONFIG_PATH, [$srcDir], $tmpDir);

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
		$process->setTimeout(120.0);
		$process->run();

		return str_replace($srcDir, 'src', $process->getOutput());
	}

	private function createScratchDir(): string
	{
		$dir = TempDirectory::inProject('latte-vartype-stability-test');
		FileSystem::createDir($dir);

		return $dir;
	}

}
