<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Utils\FileSystem;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function dirname;
use function str_replace;
use const PHP_BINARY;

/**
 * Latte's per-template customs from a {templateType} class in a spawned run: only a template declaring it sees its
 * filter or function.
 *
 * @group latte2
 */
final class TemplateTypeCustomsIntegrationTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	private const DECLARING_CLASS = 'Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures\FixtureTemplateTypeCustoms';

	private const STATIC_METHOD_CLASS = 'Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures\ProcessParamsQualificationFixture';

	public function testDeclaringTemplateWrongArgTypeReportsTheRealSignatureErrorNotUnknownFilter(): void
	{
		$output = $this->spawnSingle(
			'{templateType ' . self::DECLARING_CLASS . "}\n{varType string \$s}\n{\$s|myTplFilter}\n",
		);

		self::assertStringContainsString('myTplFilter', $output);
		self::assertStringContainsString('int', $output);
		self::assertStringNotContainsString('Unknown Latte filter', $output);
	}

	public function testDeclaringTemplateCorrectArgTypeCompilesClean(): void
	{
		$output = $this->spawnSingle(
			'{templateType ' . self::DECLARING_CLASS . "}\n{varType int \$n}\n{\$n|myTplFilter}\n",
		);

		self::assertSame('(no errors)', $output);
	}

	public function testDeclaringTemplateWrongArgTypeFunctionReportsTheRealSignatureErrorNotFunctionNotFound(): void
	{
		$output = $this->spawnSingle(
			'{templateType ' . self::DECLARING_CLASS . "}\n{varType string \$s}\n{myTplFunction(\$s)}\n",
		);

		self::assertStringContainsString('myTplFunction', $output);
		self::assertStringContainsString('int', $output);
		self::assertStringNotContainsString('not found', $output);
	}

	/**
	 * In one analysed set, a template not declaring the {templateType} still reports the identical filter name unknown.
	 */
	public function testUnrelatedTemplateInTheSameAnalysedSetStillReportsUnknownFilter(): void
	{
		$output = $this->spawnPair(
			'{templateType ' . self::DECLARING_CLASS . "}\n{varType int \$n}\n{\$n|myTplFilter}\n",
			"{varType int \$n}\n{\$n|myTplFilter}\n",
		);

		self::assertStringContainsString("unrelated.latte:2:Unknown Latte filter 'myTplFilter'.", $output);
		self::assertStringNotContainsString('declaring.latte', $output);
	}

	public function testUnrelatedTemplateInTheSameAnalysedSetStillReportsFunctionNotFound(): void
	{
		$output = $this->spawnPair(
			'{templateType ' . self::DECLARING_CLASS . "}\n{varType int \$n}\n{myTplFunction(\$n)}\n",
			"{varType int \$n}\n{myTplFunction(\$n)}\n",
		);

		self::assertStringContainsString('unrelated.latte:2:', $output);
		self::assertStringContainsString('not found', $output);
		self::assertStringNotContainsString('declaring.latte', $output);
	}

	/**
	 * A static per-template filter dispatched through `->` on the generic template instance raises no diagnostic at
	 * strict level 8.
	 */
	public function testStaticPerTemplateFilterDispatchesCleanlyThroughARealSpawn(): void
	{
		$output = $this->spawnSingle(
			'{templateType ' . self::STATIC_METHOD_CLASS . "}\n{varType string \$s}\n{\$s|docStaticFilter}\n",
		);

		self::assertSame('(no errors)', $output);
	}

	private function spawnSingle(string $latte): string
	{
		return $this->spawnFiles(['target.latte' => $latte]);
	}

	private function spawnPair(string $declaringLatte, string $unrelatedLatte): string
	{
		return $this->spawnFiles([
			'declaring.latte' => $declaringLatte,
			'unrelated.latte' => $unrelatedLatte,
		]);
	}

	/**
	 * @param array<string, string> $filesByName
	 */
	private function spawnFiles(array $filesByName): string
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = TempDirectory::inProject('latte-template-type-customs-test');
		$srcDir = $scratch . '/src';
		FileSystem::createDir($srcDir);

		foreach ($filesByName as $name => $content) {
			FileSystem::write($srcDir . '/' . $name, $content);
		}

		try {
			$isolated = LattePhpstanConfig::create(self::REAL_CONFIG_PATH, [$srcDir], $scratch . '/pstmp');

			try {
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

				$output = str_replace($projectRoot . '/', '', $process->getOutput());

				return $output === '' ? '(no errors)' : $output;
			} finally {
				$isolated->cleanup();
			}
		} finally {
			FileSystem::delete($scratch);
		}
	}

}
