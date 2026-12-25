<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function count;
use function dirname;
use function explode;
use function file_get_contents;
use function implode;
use function in_array;
use function is_array;
use function ksort;
use function preg_match;
use function preg_match_all;
use function sort;
use function sprintf;
use function str_replace;
use function stripcslashes;
use function strlen;
use function strpos;
use function strtolower;
use function substr;
use function token_get_all;
use function trim;
use const PREG_SET_ORDER;
use const SORT_STRING;
use const T_COMMENT;
use const T_CONSTANT_ENCAPSED_STRING;
use const T_DOC_COMMENT;
use const T_WHITESPACE;

/**
 * A message is the bare claim, why it holds belongs in the tip: checked over every message text the library builds and
 * every message the tests pin as emitted.
 */
final class MessageShapeTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const EXPLANATIONS = [
		'a dash clause' => '~ - ~',
		'because' => '~\bbecause\b~i',
		'a consequence' => '~,? so (this|the|it|its|that)\b~i',
		'a second sentence' => '~[.!?] [A-Z]~',
		'a line number' => '~\b(on )?line \d+|\bline %d|\.(php|latte):\d+|:%d\b~i',
	];

	private const LINE = '~\blines? (?:%[ds]|\d)|%s:%d|\.(?:php|latte):\d~i';

	/** Texts written on request, and keys no finding shows. */
	private const NAMING_LINES = [
		'src/Latte/Rule/LatteDebugDumpRule.php',
		'src/Latte/Version/Latte2/DeterministicCacheMacro.php',
	];

	/** A line moves with every edit above it, so neither a message nor a tip names one: the file and the construct do. */
	public function testNoTextNamesALine(): void
	{
		$violations = [];
		$root = dirname(__DIR__, 2);
		foreach (self::phpFiles($root . '/src') as $file) {
			$path = str_replace($root . '/', '', $file);
			foreach (in_array($path, self::NAMING_LINES, true) ? [] : self::joinedStrings($file) as $string) {
				if (preg_match(self::LINE, $string) === 1) {
					$violations[] = $path . ': ' . $string;
				}
			}
		}

		foreach (self::phpFiles($root . '/tests') as $file) {
			foreach (self::joinedStrings($file) as $string) {
				$tip = explode(' | ', $string, 2)[1] ?? '';
				if (preg_match(self::LINE, $tip) === 1) {
					$violations[] = str_replace($root . '/', '', $file) . ': ' . $tip;
				}
			}
		}

		self::assertSame([], $violations, implode("\n", $violations));
	}

	/**
	 * A tip says why: a space before its stop or a comma, an empty quoted name or a double space is a value that went
	 * missing on the way.
	 */
	public function testTipsNameTheirReason(): void
	{
		$violations = [];
		$root = dirname(__DIR__, 2);
		foreach (self::phpFiles($root . '/tests') as $file) {
			foreach (self::joinedStrings($file) as $string) {
				preg_match_all('~orisai\.nette\.[a-zA-Z.]+(?: :: | )[^|\x01]*\| ([^\x01]*)~', $string, $matches);
				foreach ($matches[1] as $tip) {
					if (preg_match('~ [.,]|\'\'|  ~', $tip) === 1) {
						$violations[] = str_replace($root . '/', '', $file) . ': ' . $tip;
					}
				}
			}
		}

		self::assertSame([], $violations);
	}

	public function testMessagesStateTheClaimOnly(): void
	{
		$violations = [];
		$messages = $this->sourceMessages() + $this->pinnedMessages();
		foreach ($this->sourceMessages() as $message => $where) {
			foreach (self::violationsOf($message) as $kind) {
				$violations[] = sprintf('%s: %s (%s)', $where, $message, $kind);
			}
		}

		foreach ($this->pinnedMessages() as $message => $where) {
			foreach (self::violationsOf($message) as $kind) {
				$violations[] = sprintf('%s: %s (%s)', $where, $message, $kind);
			}
		}

		self::assertGreaterThan(250, count($messages), 'the scan must reach the messages');
		self::assertSame([], $violations, implode("\n", $violations));
	}

	public function testTheCheckFindsAnExplanationInAMessage(): void
	{
		self::assertSame(['a dash clause'], self::violationsOf('Variable $x is never assigned - move the {varType}.'));
		self::assertSame(['because'], self::violationsOf('Filter %s is unknown because nothing registers it.'));
		self::assertSame(['a consequence'], self::violationsOf('The provider is missing, so this macro fatals.'));
		self::assertSame(['a line number'], self::violationsOf('Defined in %s on line %d.'));
		self::assertSame([], self::violationsOf('Variable $%s might not be defined.'));
	}

	/**
	 * @return list<string>
	 */
	private static function violationsOf(string $message): array
	{
		$kinds = [];
		foreach (self::EXPLANATIONS as $kind => $pattern) {
			if (preg_match($pattern, $message) === 1) {
				$kinds[] = $kind;
			}
		}

		return $kinds;
	}

	/**
	 * @return array<string, string> message text => where
	 */
	private function sourceMessages(): array
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$root = dirname(__DIR__, 2);
		$messages = [];
		foreach (self::phpFiles($root . '/src') as $file) {
			$finder = new NodeFinder();
			foreach ($finder->find($parser->parseFile($file), static fn (Node $node): bool => $node instanceof New_
					|| $node instanceof StaticCall) as $node) {
				$message = self::messageArgument($node);
				if ($message === null) {
					continue;
				}

				$text = self::textOf($message);
				if (trim($text) !== '') {
					$messages[$text] = str_replace($root . '/', '', $file) . ':' . $node->getStartLine();
				}
			}
		}

		ksort($messages);

		return $messages;
	}

	private static function messageArgument(Node $node): ?Expr
	{
		if (
			$node instanceof New_
			&& $node->class instanceof Name
			&& substr(strtolower($node->class->toString()), -strlen('\diagnostic')) === '\diagnostic'
			&& ($node->args[1] ?? null) instanceof Arg
		) {
			return $node->args[1]->value;
		}

		if (
			$node instanceof New_
			&& $node->class instanceof Name
			&& substr($node->class->toString(), -strlen('Violation')) === 'Violation'
			&& ($node->args[1] ?? null) instanceof Arg
		) {
			return $node->args[1]->value;
		}

		if (
			$node instanceof StaticCall
			&& $node->class instanceof Name
			&& substr($node->class->toString(), -strlen('RuleErrorBuilder')) === 'RuleErrorBuilder'
			&& $node->name instanceof Identifier
			&& $node->name->toString() === 'message'
			&& ($node->args[0] ?? null) instanceof Arg
		) {
			return $node->args[0]->value;
		}

		return null;
	}

	/**
	 * The literal text of a message expression, a value it cannot read standing for itself: concatenations, both
	 * branches of a condition, and a sprintf() format.
	 */
	private static function textOf(Expr $expr): string
	{
		if ($expr instanceof String_) {
			return $expr->value;
		}

		if ($expr instanceof Concat) {
			return self::textOf($expr->left) . self::textOf($expr->right);
		}

		if ($expr instanceof Ternary) {
			return ($expr->if === null ? '' : self::textOf($expr->if)) . ' | ' . self::textOf($expr->else);
		}

		if (
			$expr instanceof FuncCall
			&& $expr->name instanceof Name
			&& strtolower($expr->name->toString()) === 'sprintf'
			&& ($expr->args[0] ?? null) instanceof Arg
		) {
			return self::textOf($expr->args[0]->value);
		}

		return '{}';
	}

	/**
	 * A rule test's expected error (`[message, line, tip]`) and a spawn test's finding naming one of the library's
	 * identifiers.
	 *
	 * @return array<string, string> message text => test file
	 */
	private function pinnedMessages(): array
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$root = dirname(__DIR__, 2);
		$messages = [];
		foreach (self::phpFiles($root . '/tests') as $file) {
			if (substr($file, -8) === 'Test.php' && strpos($file, '/tests/Unit/') !== false) {
				foreach ((new NodeFinder())->findInstanceOf($parser->parseFile($file), Array_::class) as $array) {
					$first = $array->items[0] ?? null;
					$second = $array->items[1] ?? null;
					if (
						$first === null
						|| $second === null
						|| $first->key !== null
						|| !$second->value instanceof Int_
						|| (!$first->value instanceof String_ && !$first->value instanceof Concat)
					) {
						continue;
					}

					$messages[self::textOf($first->value)] = str_replace($root . '/', '', $file);
				}
			}

			foreach (self::joinedStrings($file) as $string) {
				preg_match_all(
					'~(orisai\.nette\.[a-zA-Z.]+)(?: :: | )([A-Z][^|\x01]*?)(?: \| |$|\x01)~',
					$string,
					$matches,
					PREG_SET_ORDER,
				);
				foreach ($matches as $match) {
					$messages[trim($match[2])] = str_replace($root . '/', '', $file);
				}
			}
		}

		ksort($messages);

		return $messages;
	}

	/**
	 * The string literals of a file, adjacent ones joined across `.`; an expression between them is a marker.
	 *
	 * @return list<string>
	 */
	private static function joinedStrings(string $file): array
	{
		$contents = file_get_contents($file);
		if ($contents === false) {
			return [];
		}

		$strings = [];
		$current = null;
		foreach (token_get_all($contents) as $token) {
			if (is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING) {
				$current = ($current ?? '') . self::literal($token[1]);

				continue;
			}

			if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
				continue;
			}

			if ($token === '.') {
				continue;
			}

			if ($current !== null && $token !== ',' && $token !== ')' && $token !== ']' && $token !== ';') {
				$current .= "\x01";

				continue;
			}

			if ($current !== null) {
				$strings[] = $current;
			}

			$current = null;
		}

		return $strings;
	}

	private static function literal(string $source): string
	{
		$body = substr($source, 1, -1);

		return $source[0] === "'"
			? str_replace(['\\\\', "\\'"], ['\\', "'"], $body)
			: stripcslashes($body);
	}

	/**
	 * @return list<string>
	 */
	private static function phpFiles(string $directory): array
	{
		$files = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
			if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
				continue;
			}

			$files[] = $file->getPathname();
		}

		sort($files, SORT_STRING);

		return $files;
	}

}
