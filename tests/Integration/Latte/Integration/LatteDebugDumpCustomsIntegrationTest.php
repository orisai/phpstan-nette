<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Utils\FileSystem;
use Nette\Utils\Json;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures\FixtureTemplateTypeCustoms;
use function dirname;
use const PHP_BINARY;

/**
 * dumpLatteCustoms() in spawned runs: a populated harvest, a configured but empty one, per-template entries and the
 * unqualified call a compiled template emits.
 *
 * @group latte2
 */
final class LatteDebugDumpCustomsIntegrationTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	private const ENGINE_LOADER = __DIR__ . '/../../../Unit/Latte/Customs/Fixtures/engine-loader.php';

	private const ENGINE_LOADER_THROWING = __DIR__ . '/../../../Unit/Latte/Customs/Fixtures/engine-loader-throwing.php';

	private const TEMPLATE_TYPE_CLASS = FixtureTemplateTypeCustoms::class;

	/**
	 * The expected dump of the harvest of this engine-loader, a literal; it changes when a Latte upgrade changes the
	 * stock filters, functions or macros.
	 */
	private const EXPECTED_POPULATED_MESSAGE = <<<'TEXT'
		global filters: batch, breaklines, bytes, capitalize, ceil, checkurl (checkUrl), clamp, datastream, date, escapecss (escapeCss), escapehtml (escapeHtml), escapehtmlcomment (escapeHtmlComment), escapeical (escapeICal), escapejs (escapeJs), escapeurl (escapeUrl), escapexml (escapeXml), explode, first, firstupper (firstUpper), fixturefilter (fixtureFilter), floor, implode, indent, join, last, length, lower, number, padleft (padLeft), padright (padRight), query, random, repeat, replace, replacere, reverse, round, slice, sort, spaceless, split, strip, striphtml, striptags, substr, trim, truncate, upper, webalize
		global functions: clamp, divisibleBy, even, first, fixtureFunction, last, odd, slice
		global macros: =, _, attr, block, breakIf, capture, case, class, contentType, continueIf, debugbreak, default, define, do, dump, else, elseif, elseifset, embed, extends, first, fixtureMacro, for, foreach, if, ifchanged, ifcontent, ifset, import, include, includeblock, iterateWhile, l, last, layout, parameters, php, r, rollback, sandbox, sep, skipIf, snippet, snippetArea, spaceless, switch, tag, templatePrint, templateType, trace, translate, try, var, varPrint, varType, while
		template: (none)
		template filters: (none)
		template functions: (none)
		TEXT;

	public function testPopulatedHarvestListsGlobalEntriesByKindWithOrigCaseNamesWhereTheyDiffer(): void
	{
		$message = $this->dumpOne($this->spawn(
			"{do \\OriPhpstan\\Nette\\Latte\\Testing\\dumpLatteCustoms()}\nHello.\n",
			['orisai.nette.latte.engineLoader' => self::ENGINE_LOADER],
		));

		self::assertSame(self::EXPECTED_POPULATED_MESSAGE, $message['message']);
		self::assertSame('orisai.nette.latte.debugDump', $message['identifier']);
		self::assertFalse($message['ignorable']);
	}

	/**
	 * The unqualified {do dumpLatteCustoms()} a compiled template contains reaches the rule through the real pipeline.
	 */
	public function testBareUnqualifiedFormFiresThroughTheRealCompiledPipeline(): void
	{
		$message = $this->dumpOne($this->spawn("{do dumpLatteCustoms()}\nHello.\n", []));

		self::assertSame(
			'global: no harvest source configured (orisai.nette.dic.containerLoader / orisai.nette.latte.engineLoader)'
			. "\ntemplate: (none)\ntemplate filters: (none)\ntemplate functions: (none)",
			$message['message'],
		);
		self::assertSame('orisai.nette.latte.debugDump', $message['identifier']);
	}

	public function testEmptyHarvestReportsNoneForEveryGlobalKindWhenTheConfiguredSourceYieldsNothing(): void
	{
		$message = $this->dumpOne($this->spawn(
			"{do \\OriPhpstan\\Nette\\Latte\\Testing\\dumpLatteCustoms()}\nHello.\n",
			['orisai.nette.latte.engineLoader' => self::ENGINE_LOADER_THROWING],
		));

		self::assertSame(
			"global filters: (none)\nglobal functions: (none)\nglobal macros: (none)"
			. "\ntemplate: (none)\ntemplate filters: (none)\ntemplate functions: (none)",
			$message['message'],
		);
	}

	public function testPerTemplateEntriesAreListedWithTheDeclaringClassAndGlobalReportsNoSourceConfigured(): void
	{
		$message = $this->dumpOne($this->spawn(
			'{templateType ' . self::TEMPLATE_TYPE_CLASS . "}\n"
			. "{do \\OriPhpstan\\Nette\\Latte\\Testing\\dumpLatteCustoms()}\nHello.\n",
			[],
		));

		self::assertSame(
			'global: no harvest source configured (orisai.nette.dic.containerLoader / orisai.nette.latte.engineLoader)'
			. "\ntemplate: " . self::TEMPLATE_TYPE_CLASS
			. "\ntemplate filters: myTplFilter (" . self::TEMPLATE_TYPE_CLASS . ')'
			. "\ntemplate functions: myTplFunction (" . self::TEMPLATE_TYPE_CLASS . ')',
			$message['message'],
		);
	}

	/**
	 * @param list<array{message: string, line: int, ignorable: bool, identifier: string}> $messages
	 * @return array{message: string, line: int, ignorable: bool, identifier: string}
	 */
	private function dumpOne(array $messages): array
	{
		self::assertCount(1, $messages);

		return $messages[0];
	}

	/**
	 * @param array<string, bool|int|string|list<string>> $extraParameters
	 * @return list<array{message: string, line: int, ignorable: bool, identifier: string}>
	 */
	private function spawn(string $latte, array $extraParameters): array
	{
		$projectRoot = dirname(__DIR__, 4);
		$scratch = TempDirectory::inProject('latte-debug-dump-customs-integration-test');
		$srcDir = $scratch . '/src';
		FileSystem::createDir($srcDir);

		try {
			FileSystem::write($srcDir . '/target.latte', $latte);

			$isolated = LattePhpstanConfig::create(
				self::REAL_CONFIG_PATH,
				[$srcDir],
				$scratch . '/pstmp',
				$extraParameters,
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
				$process->setTimeout(120.0);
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
		} finally {
			FileSystem::delete($scratch);
		}
	}

}
