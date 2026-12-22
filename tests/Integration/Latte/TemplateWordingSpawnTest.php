<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_unique;
use function array_values;
use function basename;
use function count;
use function dirname;
use function in_array;
use function preg_match;
use function sort;
use function strlen;
use function substr;

/**
 * Findings on a template name what its author wrote, never the compiled class, its members or the variables of the
 * compiler.
 */
final class TemplateWordingSpawnTest extends BaseTestCase
{

	private const COMPILED_NAME = '~Latte(?:Tpl|Edge)_|\blatte(?:Main|Prepare)|\bblock[A-Z0-9_]\w*\(|\$prop_\d|ʟ_~';

	/** The findings quoting what the template itself writes, also where that is a compiled name. */
	private const QUOTING = ['orisai.nette.latte.internalAccess', 'orisai.nette.latte.parseError'];

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('template-wording');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheMainContentIsTheFile(): void
	{
		$this->project->write(
			'src/a.latte',
			"{varType array \$list}\n{varType Missing \$gone}\n{foreach \$list as \$item}{=(string) \$item}{/foreach}{\$gone->a}\n",
		);

		self::assertSame(
			[
				'3 class.notFound Access to property $a on an unknown class Missing.',
				'3 class.notFound Parameter $gone of the file has invalid type Missing.',
				'3 missingType.iterableValue File has parameter $list with no value type specified in iterable type array.',
			],
			$this->analyse(['class.notFound', 'missingType.iterableValue']),
		);
	}

	public function testABlockAndADefineAreNamedAsWritten(): void
	{
		$this->project->write(
			'src/a.latte',
			"{define item, array \$rows, \$free}{/define}\n{include item, 'x', 2}\n{block col-value}{/block}\n"
				. "{define gone, Missing \$m}{/define}\n",
		);

		self::assertSame(
			[
				'1 missingType.iterableValue Block item has parameter $rows with no value type specified in iterable type array.',
				'1 missingType.parameter Block item has parameter $free with no type specified.',
				'2 argument.type Parameter $rows of block item expects array, string given.',
				'4 class.notFound Parameter $m of block gone has invalid type Missing.',
			],
			$this->analyse(
				['missingType.iterableValue', 'missingType.parameter', 'argument.type', 'class.notFound'],
			),
		);
	}

	public function testABlockOfADynamicNameAndASnippet(): void
	{
		$this->project->write(
			'src/a.latte',
			"{varType array \$list}\n{varType string \$d}\n{block \$d}{/block}\n{block \"x-\$d\"|upper}{/block}\n"
				. "<b n:block=\"\$d\"></b>\n{snippet s1}{/snippet}\n{snippet}{/snippet}\n<i n:snippet=\"s2\"></i>\n",
		);

		$subjects = [];
		foreach ($this->analyse(['missingType.iterableValue']) as $finding) {
			self::assertSame(
				1,
				preg_match(
					'~^(\d+) \S+ (.+) has parameter \$list with no value type specified in iterable type array\.$~',
					$finding,
					$match,
				),
			);
			$subjects[] = $match[1] . ' ' . $match[2];
		}

		self::assertSame(
			['3 Block $d', '4 Block "x-$d"', '5 Block $d', '6 File', '6 Snippet s1', '7 Snippet', '8 Snippet s2'],
			$subjects,
		);
	}

	public function testAVariableDeclaredInTheTemplate(): void
	{
		$this->project->write(
			'src/a.latte',
			"{var array \$list = []}{foreach \$list as \$item}{=(string) \$item}{/foreach}\n{var int \$n = 'x'}{\$n}\n"
				. "text\n{varType Missing \$later}{\$later->a}\n{default bool \$flag = false}{if \$flag}y{/if}\n",
		);

		self::assertSame(
			[
				'1 missingType.iterableValue Variable $list type has no value type specified in iterable type array.',
				'2 assign.propertyType Variable $n (int) does not accept string.',
				'4 class.notFound Access to property $a on an unknown class Missing.',
				'4 class.notFound Variable $later has unknown class Missing as its type.',
			],
			$this->analyse([
				'missingType.iterableValue',
				'assign.propertyType',
				'class.notFound',
				'property.onlyRead',
				'property.tooWideBool',
				'property.unusedType',
			]),
		);
	}

	public function testTheObjectOfTheTemplate(): void
	{
		$this->project->write('src/a.latte', "{do \$this->nope()}\n{block b}{/block}{\$this}\n");

		self::assertSame(
			[
				'1 method.notFound Call to an undefined method Latte\Runtime\Template::nope().',
				'2 echo.nonString Parameter #1 ($this(Latte\Runtime\Template)) of echo cannot be converted to string.',
			],
			$this->analyse(['method.notFound', 'echo.nonString']),
		);
	}

	public function testNoFindingOfAnyFixtureNamesTheCompiledCode(): void
	{
		$tests = dirname(__DIR__, 2);
		$count = 0;
		foreach (Finder::findFiles('*.latte')->from($tests) as $file) {
			$path = (string) $file;
			$this->project->write('src' . substr($path, strlen($tests)), FileSystem::read($path));
			$count++;
		}

		self::assertGreaterThan(300, $count);

		$leaks = [];
		$identifiers = [];
		foreach ($this->messages(true) as $message) {
			self::assertNotNull($message['identifier'], $message['message']);
			$identifiers[$message['identifier']] = true;
			$text = $message['message'] . ' '
				. $this->project->tipOf($message['file'], $message['line'], $message['message']);
			if (
				preg_match(self::COMPILED_NAME, $text) === 1
				&& !in_array($message['identifier'], self::QUOTING, true)
			) {
				$leaks[] = $message['identifier'] . ' ' . $text;
			}
		}

		self::assertSame([], array_values(array_unique($leaks)));
		self::assertGreaterThan(20, count($identifiers));
	}

	/**
	 * @param list<string> $identifiers
	 * @return list<string>
	 */
	private function analyse(array $identifiers): array
	{
		$findings = [];
		foreach ($this->messages() as $message) {
			if (in_array($message['identifier'], $identifiers, true)) {
				self::assertSame('a.latte', basename($message['file']));
				$findings[] = $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message'];
			}
		}

		sort($findings);

		return $findings;
	}

	/**
	 * @return list<array{file: string, line: int, message: string, identifier: string|null}>
	 */
	private function messages(bool $bleedingEdge = false): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'level' => 'max',
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
			[],
			[],
			$bleedingEdge
				? [
					$this->project->extensionConfig(),
					dirname(__DIR__, 3) . '/' . VendorDirectory::name() . '/phpstan/phpstan/conf/bleedingEdge.neon',
				]
				: null,
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		return $result['messages'];
	}

}
