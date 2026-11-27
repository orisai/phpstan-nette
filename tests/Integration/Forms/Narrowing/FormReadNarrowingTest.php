<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Narrowing;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_diff;
use function array_diff_key;
use function array_keys;
use function array_merge;
use function array_unique;
use function count;
use function dirname;
use function explode;
use function getenv;
use function getmypid;
use function implode;
use function ksort;
use function preg_grep;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function sort;
use function str_replace;
use function stripos;
use function strlen;
use function strpos;
use function substr;
use function sys_get_temp_dir;
use function uniqid;
use function var_export;
use const PHP_BINARY;
use const PREG_GREP_INVERT;
use const PREG_SET_ORDER;

/**
 * Every form read of the Forms fixtures - a literal child of a form container, its values, a method's form parameter -
 * and every finding, analysed with the traced shapes (`forms.internals.tracedShapes`) and without them. Each difference
 * is pinned in Narrowing/differences.php with its class (UPDATE_SNAPSHOTS=1 rewrites the facts and keeps the classes):
 * a read only ever gets more precise, a finding appears only where the trace proves it and disappears only where the
 * trace proves the code correct. A difference of no class, a less precise read and a certain finding of no class fail.
 */
final class FormReadNarrowingTest extends BaseTestCase
{

	public const NARROWER = 'narrower';

	public const OPENED = 'opened where the two answers contradict';

	// A name a closed indexed shape claims absent is possibly there where the trace says it may be (design-rulings.md,
	// 2026-11-27).
	public const POSSIBLY_ADDED = 'possibly there by the trace';

	public const FINDING_GONE = 'correct code no longer reported';

	public const FINDING_PROVEN = 'proven by the trace';

	public const FINDING_WEAKER = 'possible where the trace does not know';

	private const PREFIX = 'Tests\\OriPhpstan\\Nette\\';

	public function testTheTracedShapesOnlyNarrowTheReads(): void
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('The differences are pinned for the primary dependency profile.');
		}

		$root = dirname(__DIR__, 3);
		[$withReads, $withFindings] = self::analyse($root, __DIR__ . '/narrowing.neon');
		[$withoutReads, $withoutFindings] = self::analyse($root, __DIR__ . '/narrowing-off.neon');
		self::assertNotSame([], $withReads);
		self::assertSame(
			[],
			array_keys(array_diff_key($withoutReads, $withReads)),
			'a form read the trace no longer types',
		);

		$expectedFile = __DIR__ . '/differences.php';
		/** @var array<string, array{string, string}> $expected */
		$expected = require $expectedFile;
		$differences = [];
		foreach ($withReads as $key => $type) {
			if ($type !== ($withoutReads[$key] ?? '-')) {
				$differences['read ' . $key] = self::short($withoutReads[$key] ?? '-') . ' -> ' . self::short($type);
			}
		}

		foreach (array_unique(array_merge(array_keys($withFindings), array_keys($withoutFindings))) as $line) {
			$gone = array_diff($withoutFindings[$line] ?? [], $withFindings[$line] ?? []);
			$new = array_diff($withFindings[$line] ?? [], $withoutFindings[$line] ?? []);
			if ($gone === [] && $new === []) {
				continue;
			}

			$kind = preg_grep(
				'~^(Dumped type:|Component shape does not match)~',
				[...$gone, ...$new],
				PREG_GREP_INVERT,
			) === []
				? 'dump '
				: 'finding ';
			$parts = [];
			foreach ($gone as $message) {
				$parts[] = '- ' . $message;
			}

			foreach ($new as $message) {
				$parts[] = '+ ' . $message;
			}

			$differences[$kind . $line] = implode(' ; ', $parts);
		}

		ksort($differences);
		$classified = [];
		foreach ($differences as $key => $difference) {
			$classified[$key] = [$expected[$key][0] ?? 'unclassified', $difference];
		}

		if (getenv('UPDATE_SNAPSHOTS') === '1') {
			FileSystem::write(
				$expectedFile,
				"<?php declare(strict_types = 1);\n\n// phpcs:ignoreFile\n\nreturn " . var_export(
					$classified,
					true,
				) . ";\n",
			);
		}

		foreach ($withFindings as $line => $messages) {
			foreach (array_diff($messages, $withoutFindings[$line] ?? []) as $message) {
				if (preg_match(
					"~^Form component '(?<name>[^']+)' (?:may not|does not) exist\\.~",
					$message,
					$name,
				) !== 1) {
					continue;
				}

				[$file, $number] = explode(':', $line);
				self::assertFalse(
					self::addedEarlierInTheFunction($root . '/' . $file, (int) $number, $name['name']),
					$line . ': ' . $message . ' - the function holding the read adds the name in a statement that certainly ran before it',
				);
			}
		}

		foreach ($classified as $key => [$class, $difference]) {
			$kind = explode(' ', $key, 2)[0];
			$allowed = $kind === 'finding'
				? [self::FINDING_GONE, self::FINDING_PROVEN, self::FINDING_WEAKER]
				: [self::NARROWER, self::OPENED, self::POSSIBLY_ADDED];
			self::assertContains(explode(': ', $class, 2)[0], $allowed, $key . ': ' . $difference);
			if ($kind !== 'finding') {
				continue;
			}

			foreach (explode(' ; ', $difference) as $part) {
				self::assertFalse(
					strpos($part, '+ ') === 0 && strpos($part, ' may ') === false && strpos(
						$part,
						'+ Dumped type:',
					) !== 0
						&& strpos($class, self::FINDING_PROVEN) !== 0,
					$key . ': a certain finding appears only where the trace proves it',
				);
			}
		}

		self::assertSame($expected, $classified);
	}

	// An independent guard against a traced answer that downgrades what the read's own code proves: an add of the name
	// (an `add*('name'` call or a write `['name'] =`) on the variable the read is on, in a statement of the body of the
	// function holding the read, before the statement holding it, with no unset(), removeComponent() or assignment of
	// the variable in between (an assignment binds it to another object, which never got the name).
	private static function addedEarlierInTheFunction(string $file, int $line, string $name): bool
	{
		$source = FileSystem::read($file);
		$quoted = preg_quote($name, '~');
		if (
			preg_match(
				'~(?<receiver>\$\w+)(?:\[\'' . $quoted . '\'\]|->getComponent\(\'' . $quoted . '\')~',
				explode("\n", $source)[$line - 1] ?? '',
				$read,
			) !== 1
		) {
			return false;
		}

		$stmts = (new ParserFactory())->createForNewestSupportedVersion()->parse($source) ?? [];
		$functions = (new NodeFinder())->find(
			$stmts,
			static fn (Node $node): bool => $node instanceof FunctionLike
				&& $node->getStmts() !== null
				&& $node->getStartLine() <= $line
				&& $line <= $node->getEndLine(),
		);
		$function = $functions === [] ? null : $functions[count($functions) - 1];
		if (!$function instanceof FunctionLike) {
			return false;
		}

		$added = false;
		foreach ($function->getStmts() ?? [] as $stmt) {
			if ($stmt->getStartLine() >= $line) {
				break;
			}

			$printed = (new Standard())->prettyPrint([$stmt]);
			if (
				strpos($printed, 'unset(') !== false
				|| stripos($printed, 'removeComponent(') !== false
				|| preg_match('~^' . preg_quote($read['receiver'], '~') . ' = ~', $printed) === 1
			) {
				$added = false;
			}

			if (
				$stmt instanceof Expression
				&& preg_match(
					'~^' . preg_quote(
						$read['receiver'],
						'~',
					) . '(?:->add\w*\(\'' . $quoted . '\'|\[\'' . $quoted . '\'\] = )~',
					$printed,
				) === 1
			) {
				$added = true;
			}
		}

		return $added;
	}

	// The template form reads through the Latte bridge (FormPairing), each form built outside its factory, with the
	// traced shapes and without them, each run in its steady state (the second over the same discovery store).
	public function testTheTracedShapesOnlyNarrowTheTemplateReads(): void
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('The differences are pinned for the primary dependency profile.');
		}

		$root = dirname(__DIR__, 4);
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		self::assertSame(
			[
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:15 Control \'nope\' does not exist on form \'helperForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:19 Control \'nope\' does not exist on form \'dynamicForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:3 Control \'nope\' does not exist on form \'traitForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
			],
			self::templateFindings($root, false),
		);
		self::assertSame(
			[
				// Proven by the trace: a form a static factory and a generated factory build.
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:11 Control \'nope\' does not exist on form \'generatedForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:15 Control \'nope\' does not exist on form \'helperForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:19 Control \'nope\' does not exist on form \'dynamicForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:3 Control \'nope\' does not exist on form \'traitForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:7 Control \'nope\' does not exist on form \'staticForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
			],
			self::templateFindings($root, true),
		);
		// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	}

	/**
	 * @return list<string>
	 */
	private static function templateFindings(string $root, bool $traced): array
	{
		$templates = __DIR__ . '/Fixtures';
		$tmpDir = sys_get_temp_dir() . '/forms-narrowing-' . getmypid() . '-' . uniqid('', true);
		$store = $tmpDir . '/discovery';
		DiscoveryStore::bootstrap($store, ['tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte']);
		try {
			$out = '';
			for ($run = 0; $run < 2; $run++) {
				$isolated = LattePhpstanConfig::create(
					__DIR__ . '/templates.neon',
					[$templates],
					$tmpDir,
					[
						'orisai.nette.latte.discovery.storePath' => $store,
						'orisai.nette.latte.firstPartyPaths' => [$templates],
						'orisai.nette.forms.internals.tracedShapes' => $traced,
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
			}
		} finally {
			FileSystem::delete($tmpDir);
		}

		preg_match_all(
			'~^' . preg_quote($root, '~') . '/(?<file>.+?\.latte):(?<line>\d+):(?<message>.*)$~m',
			$out,
			$matches,
			PREG_SET_ORDER,
		);
		$findings = [];
		foreach ($matches as $match) {
			$findings[] = $match['file'] . ':' . $match['line'] . ' ' . self::short($match['message']);
		}

		sort($findings);

		return $findings === [] ? [$out] : $findings;
	}

	/**
	 * @return array{array<string, string>, array<string, list<string>>}
	 */
	private static function analyse(string $root, string $config): array
	{
		$isolated = IsolatedPhpstanConfig::create($config);
		try {
			$process = new Process(
				[
					PHP_BINARY,
					dirname($root) . '/' . VendorDirectory::name() . '/bin/phpstan',
					'analyse',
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

		preg_match_all('~^(?<file>/.+?\.php):(?<line>\d+):(?<message>.*)$~m', $out, $matches, PREG_SET_ORDER);
		self::assertNotSame([], $matches, $out);

		$reads = [];
		$findings = [];
		foreach ($matches as $match) {
			$file = substr($match['file'], strlen($root) + 1);
			if (
				preg_match(
					'~^' . FormReadTypeRule::PREFIX . '\|(?<kind>[^|]+)\|(?<pos>\d+-\d+)\|(?<type>.*?)(?: \[identifier=[^\]]+\])?$~',
					$match['message'],
					$read,
				) === 1
			) {
				$reads[$file . ':' . $match['line'] . ':' . $read['kind'] . ':' . $read['pos']] = $read['type'];

				continue;
			}

			$findings[$file . ':' . $match['line']][] = self::short($match['message']);
		}

		ksort($reads);
		ksort($findings);

		return [$reads, $findings];
	}

	private static function short(string $type): string
	{
		return str_replace([self::PREFIX, 'Nette\\Forms\\Controls\\'], ['~', ''], $type);
	}

}
