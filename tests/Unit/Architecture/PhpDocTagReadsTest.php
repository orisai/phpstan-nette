<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Architecture;

use FilesystemIterator;
use OriPhpstan\Trace\Support\PhpDocTags;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_keys;
use function assert;
use function file_get_contents;
use function ksort;
use function preg_match;
use function str_replace;
use function strlen;
use function substr;

/**
 * A standard PHPDoc tag is looked for in a doc comment through PhpDocTags only, which knows the prefixed ones.
 */
final class PhpDocTagReadsTest extends TestCase
{

	use VersionGroupGate;

	private const Message = 'Take a standard PHPDoc tag from PHPStan\'s resolved PHPDoc, or from the text by '
		. PhpDocTags::class . ' (its docs/internals/phpdoc-tags.md), or list the place here with why the prefixed tags do not'
		. ' matter there.';

	private const Tag = '(?:var|param|return|throws|extends|inherits|implements|use|template|mixin|method|property)';

	public function testStandardTagsAreReadByPhpDocTagsOnly(): void
	{
		$found = [];
		foreach (self::members() as $name => $member) {
			if (self::matchesTags($member)) {
				$found[] = $name;
			}
		}

		self::assertSame(array_keys(self::listed()), $found, self::Message);
	}

	/**
	 * @return iterable<string, array{string, bool}>
	 */
	public static function provideReads(): iterable
	{
		yield 'pattern' => ['preg_match(\'~@var\s+(\w+)~\', $doc);', true];
		yield 'pattern of prefixes' => ['$p = \'~@(?:phan-|psalm-)?\' . $tag;', true];
		yield 'pattern of several tags' => ['$p = \'#^@(?:[\w-]*-)?(mixin|extends)\b#\';', true];
		yield 'needle' => ['strpos($doc, \'* @return \');', true];
		yield 'name' => ['$node->getTagsByName(\'@throws\');', true];
		yield 'prefixed name' => ['$tags = [\'phpstan-var\'];', true];
		yield 'the class' => ['preg_match(\'~\' . PhpDocTags::pattern(PhpDocTags::Var) . \'\s~\', $doc);', false];
		yield 'another tag' => ['preg_match(\'~@orisai-x-var\s~\', $doc);', false];
		yield 'a message' => ['$m = \'PHPDoc tag @return contains unresolvable type.\';', false];
		yield 'a written comment' => ['$doc = \'/** @var \' . $type . \' */\';', false];
		yield 'a package' => ['$package = \'orisai/phpstan-var\';', false];
	}

	/**
	 * @dataProvider provideReads
	 */
	public function testAReadByHandIsFound(string $code, bool $found): void
	{
		$nodes = (new ParserFactory())->createForNewestSupportedVersion()->parse(
			'<?php class A { function a() { ' . $code . ' } }',
		) ?? [];

		self::assertSame($found, self::matchesTags($nodes[0]));
	}

	private static function matchesTags(Node $member): bool
	{
		$finder = new NodeFinder();
		$searched = $finder->find(
			[$member],
			static fn (Node $node): bool => $node instanceof FuncCall
				&& $node->name instanceof Name
				&& preg_match('~^(?:preg_|str(?!val)|substr_count|explode)~', $node->name->getLast()) === 1,
		);
		foreach (self::literals($searched) as $literal) {
			if (preg_match('~@(?:.*(?<![\w-]))?' . self::Tag . '(?!\w)~s', $literal) === 1) {
				return true;
			}
		}

		foreach (self::literals([$member]) as $literal) {
			if (
				preg_match('~^@' . self::Tag . '(?:-read|-write)?$~D', $literal) === 1
				|| preg_match(
					'~(?<![/\w])(?:phan|psalm|phpstan)-(?:$|[|)\]]|(?:real-)?' . self::Tag . '\b)~',
					$literal,
				) === 1
				|| preg_match('~^([\~#%]|/(?!\*)).*@(?:.*(?<![\w-]))?' . self::Tag . '(?!\w)~s', $literal) === 1
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<Node> $nodes
	 * @return list<string>
	 */
	private static function literals(array $nodes): array
	{
		$literals = [];
		foreach ((new NodeFinder())->find($nodes, static fn (): bool => true) as $node) {
			if ($node instanceof Node\Scalar\String_ || $node instanceof Node\InterpolatedStringPart) {
				$literals[] = $node->value;
			}
		}

		return $literals;
	}

	/**
	 * @return array<string, Node> by file and method or constant
	 */
	private static function members(): array
	{
		$root = __DIR__ . '/../../../src';
		$parser = (new ParserFactory())->createForNewestSupportedVersion();
		$members = [];
		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
		);
		foreach ($files as $file) {
			assert($file instanceof SplFileInfo);
			$path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$nodes = $parser->parse((string) file_get_contents($file->getPathname())) ?? [];
			foreach ((new NodeFinder())->findInstanceOf($nodes, ClassMethod::class) as $method) {
				$members[$path . '::' . $method->name->name] = $method;
			}

			foreach ((new NodeFinder())->findInstanceOf($nodes, ClassConst::class) as $constants) {
				foreach ($constants->consts as $constant) {
					$members[$path . '::' . $constant->name->name] = $constant;
				}
			}
		}

		ksort($members);

		return $members;
	}

	/**
	 * @return array<string, string> method or constant => why the prefixed tags do not matter there
	 */
	private static function listed(): array
	{
		return [
			'Latte/Postprocess/DeclarationInjector.php::buildParamsAndDocs' => 'written into the generated code, not read',
			'Latte/Postprocess/DeclarationInjector.php::prependPathPrologue' => 'written into the generated code, not read',
			'Support/MagicProperties.php::of' => 'nette/utils reads the plain tags at run time',
			'Support/MagicProperties.php::setter' => 'nette/utils reads the plain tags at run time',
		];
	}

}
