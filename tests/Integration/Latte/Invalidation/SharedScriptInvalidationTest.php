<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Tests\OriPhpstan\Nette\Integration\Tracing\Includes\FixtureIncludeResolver;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function array_keys;
use function basename;
use function file_get_contents;
use function glob;
use function is_array;
use function ksort;
use function sha1_file;
use function sprintf;
use function str_replace;
use function strncmp;
use function unserialize;

/**
 * After an edit of a script that pages include, the kept render facts are those a clean run computes, and a page is
 * traced again only where the edit may change its facts.
 */
final class SharedScriptInvalidationTest extends LatteInvalidationMatrixCase
{

	private const SHARED = <<<'PHP'
<?php declare(strict_types = 1);

$prefix = '';
$label = static function (string $text): string {
	return $text . '!';
};

/** @var string $language */
$language = $_GET['language'] ?? 'en';

function name(): string
{
	return 'x';
}

$name = $label('x');

PHP;

	private const FILTERS = <<<'PHP'
<?php declare(strict_types = 1);

function addFilters(Latte\Engine $latte): void
{
	$latte->addFilter('shout', static function (string $text): string {
		return $text . '!';
	});
}

function addOtherFilters(Latte\Engine $latte): void
{
	$latte->addFilter('whisper', 'strtolower');
}

PHP;

	private const SETUP = <<<'PHP'
<?php declare(strict_types = 1);

function setUpEngine(Latte\Engine $latte): void
{
	addFilters($latte);
}

PHP;

	public function testAnEditOfASharedScript(): void
	{
		$edits = [
			'a comment at the end' => ["\$label('x');\n", "\$label('x');\n// comment\n", []],
			'a comment moving the code' => ['$prefix = ', "// comment\n\n\$prefix = ", []],
			'a comment in a closure' => ["\treturn \$text", "\t// comment\n\treturn \$text", []],
			'a comment in a line' => ['$name =', '/* comment */ $name =', []],
			'a PHPDoc' => ['@var string', '@var non-empty-string', ['both.php', 'one.php']],
			'a function' => ["return 'x';", "return 'y';", ['both.php', 'one.php']],
			'the code' => ["\$name = \$label('x');", '$name = 1;', ['both.php', 'one.php']],
		];

		$this->assertFacts('scripts/shared.php', self::SHARED, $edits);
	}

	public function testAnEditOfASharedScriptTheFactsNameLinesOf(): void
	{
		$edits = [
			'a comment at the end' => ["\n}\n", "\n}\n// comment\n", ['both.php']],
			'a comment moving the code' => ['$latte->', "// comment\n\t\$latte->", ['both.php']],
		];

		$this->assertFacts('functions.php', self::FILTERS, $edits);
	}

	public function testAnEditOfASharedFunctionTheFactsNameNoLineOf(): void
	{
		$edits = [
			'a comment moving the code' => ["\tadd", "\t// comment\n\tadd", []],
			'the code' => ['addFilters', 'addOtherFilters', ['both.php']],
		];

		$this->assertFacts('setup.php', self::SETUP, $edits);
	}

	public function testAnEditOfAPage(): void
	{
		$page = self::page("require __DIR__ . '/shared.php'; // include-targets: shared.php\n");

		$this->assertFacts('scripts/one.php', $page, [
			'a comment' => ['echo', "// comment\necho", ['one.php']],
		]);
	}

	/**
	 * @return array<string, mixed>
	 */
	protected function scratchServices(): array
	{
		return [
			'scratchIncludes' => [
				'class' => FixtureIncludeResolver::class,
				'tags' => ['orisai.trace.includeResolver'],
			],
		];
	}

	/**
	 * @param array<string, array{string, string, list<string>}> $edits what is replaced by what in the file as the edits
	 *     before left it, and the pages to trace again
	 */
	private function assertFacts(string $file, string $code, array $edits): void
	{
		$scenario = $this->newScenario('shared-script');

		try {
			$this->seed($scenario);
			$scenario->write('scripts/shared.php', self::SHARED);
			$scenario->write('functions.php', self::FILTERS);
			$scenario->write('setup.php', self::SETUP);
			$scenario->write(
				'scripts/one.php',
				self::page("require __DIR__ . '/shared.php'; // include-targets: shared.php\n"),
			);
			$scenario->write(
				'scripts/both.php',
				self::page("require __DIR__ . '/shared.php'; // include-targets: shared.php\nsetUpEngine(\$latte);\n"),
			);
			$scenario->write('scripts/page.latte', "{\$name->x}\n");

			$scenario->write($file, $code);
			$scenario->pristine();
			$kept = self::envelopes($scenario);
			self::assertSame(['both.php', 'one.php'], array_keys($kept));
			self::assertArrayHasKey(
				$scenario->getSourceDir() . '/scripts/shared.php',
				$kept['one.php']['records'],
				'the page is traced into the script it includes',
			);

			foreach ($edits as $label => [$before, $after, $traced]) {
				self::assertStringContainsString($before, $code, $label);
				$path = $scenario->getSourceDir() . '/' . $file;
				$hash = (string) sha1_file($path);
				$code = str_replace($before, $after, $code);
				$scenario->write($file, $code);
				$warm = $scenario->settle();
				$envelopes = self::envelopes($scenario);

				$tracedAgain = [];
				foreach ($envelopes as $page => $envelope) {
					$record = $envelope['records'][$path] ?? $hash;
					if (strncmp($record, $hash, 40) !== 0) {
						$tracedAgain[] = $page;
					}
				}

				self::assertSame($traced, $tracedAgain, $label);

				$clean = $scenario->pristine();
				self::assertSame($clean->getErrorText(), $warm->getErrorText(), $label);
				$cleanEnvelopes = self::envelopes($scenario);
				foreach ($envelopes as $page => $envelope) {
					self::assertSame(
						$cleanEnvelopes[$page]['facts'] ?? null,
						$envelope['facts'],
						sprintf('%s: the facts of %s are those of a clean run', $label, $page),
					);
				}
			}
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return array<string, array{facts: array<mixed>, records: array<string, string>}> what is kept of each page
	 */
	private static function envelopes(InvalidationScenario $scenario): array
	{
		$envelopes = [];
		$pattern = $scenario->getTmpDir() . '/latte-analysis-cache/v*/*.ser';
		$files = glob($pattern);
		foreach ($files === false ? [] : $files as $file) {
			$envelope = unserialize((string) file_get_contents($file));
			if (!is_array($envelope) || !isset($envelope['facts'], $envelope['readSetHashes'])) {
				continue;
			}

			/** @var array{readSet: list<string>} $facts */
			$facts = $envelope['facts'];
			/** @var array<string, string> $records */
			$records = $envelope['readSetHashes'];
			foreach ($facts['readSet'] as $read) {
				$page = basename($read);
				if ($page === 'one.php' || $page === 'both.php') {
					$envelopes[$page] = ['facts' => $facts, 'records' => $records];
				}
			}
		}

		ksort($envelopes);

		return $envelopes;
	}

	private static function page(string $includes): string
	{
		return "<?php declare(strict_types = 1);\n\n"
			. "\$latte = new Latte\\Engine();\n"
			. $includes
			. "echo \$latte->renderToString(__DIR__ . '/page.latte', ['name' => \$name]);\n";
	}

}
