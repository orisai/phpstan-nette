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
use function count;
use function dirname;
use function explode;
use function getmypid;
use function ksort;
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
use const PHP_BINARY;
use const PREG_SET_ORDER;

/**
 * Every form read of the Forms fixtures - a literal child of a form container, its values, a method's form parameter -
 * and every finding, analysed on the traced shapes: no certain or possible finding of a missing component claims a name
 * the read's own function added to the same variable in a statement that certainly ran before it.
 */
final class FormReadNarrowingTest extends BaseTestCase
{

	private const PREFIX = 'Tests\\OriPhpstan\\Nette\\';

	public function testNoFindingDowngradesAnAddTheReadsOwnCodeProves(): void
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('The fixtures are analysed on the primary dependency profile.');
		}

		$root = dirname(__DIR__, 3);
		[$reads, $findings] = self::analyse($root, __DIR__ . '/narrowing.neon');
		self::assertNotSame([], $reads);
		foreach ($findings as $line => $messages) {
			foreach ($messages as $message) {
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

	// The template form reads through the Latte bridge (FormPairing), each form built outside its factory, in its steady
	// state (the second run over the same discovery store): a form a trait, a helper, a static factory, a generated
	// factory and a dynamic builder build.
	public function testTheTemplateReadsOfFormsBuiltOutsideTheirFactory(): void
	{
		if (VendorDirectory::name() !== 'vendor') {
			self::markTestSkipped('The fixtures are analysed on the primary dependency profile.');
		}

		$root = dirname(__DIR__, 4);
		// phpcs:disable SlevomatCodingStandard.Files.LineLength.LineTooLong
		self::assertSame(
			[
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:11 Control \'nope\' does not exist on form \'generatedForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:15 Control \'nope\' does not exist on form \'helperForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:19 Control \'nope\' does not exist on form \'dynamicForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:3 Control \'nope\' does not exist on form \'traitForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
				'tests/Integration/Forms/Narrowing/Fixtures/narrowing.latte:7 Control \'nope\' does not exist on form \'staticForm\' (~Integration\\Forms\\Narrowing\\Fixtures\\NarrowingTemplateControl).',
			],
			self::templateFindings($root),
		);
		// phpcs:enable SlevomatCodingStandard.Files.LineLength.LineTooLong
	}

	/**
	 * @return list<string>
	 */
	private static function templateFindings(string $root): array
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
