<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Composer\InstalledVersions;
use Generator;
use Nette\Utils\FileSystem;
use Nette\Utils\Finder;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_map;
use function array_unique;
use function array_values;
use function basename;
use function count;
use function dirname;
use function in_array;
use function preg_match;
use function preg_replace;
use function range;
use function sort;
use function strlen;
use function strncmp;
use function substr;

/**
 * Findings on a template name what its author wrote, never the compiled class, its members or the variables of the
 * compiler.
 */
final class TemplateWordingSpawnTest extends BaseTestCase
{

	use VersionGroupGate;

	private const COMPILED_NAME = '~Latte(?:Tpl|Edge)_|\blatte(?:Main|Prepare)|\bblock[A-Z0-9_]\w*\(|\$prop_\d|ʟ_~';

	/** A helper the compiled code calls, of this library or of Latte. */
	private const HELPER_NAME = '~Latte\\\\Runtime\\\\\w*(?:Helpers|Filters)|Latte\\\\Essential\\\\(?:Filters|Nodes)|CacheMacro~';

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

		// Latte marks the line of a block of a dynamic name since 3.1.13.
		$file = InstalledVersionsGuard::satisfies('latte/latte', '>=3.1.13') ? '3 File' : '6 File';
		$expected = [
			'3 Block $d',
			'4 Block "x-$d"',
			'5 Block $d',
			$file,
			'6 Snippet s1',
			'7 Snippet',
			'8 Snippet s2',
		];
		sort($expected);
		sort($subjects);
		self::assertSame($expected, $subjects);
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

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider provideCalls
	 */
	public function testACallIsNamedByWhatItIsWrittenAs(string $type, string $template, array $expected): void
	{
		$this->project->write('src/a.latte', "{varType $type \$n}\n" . $template);

		self::assertSame(
			$expected,
			$this->analyse(['argument.type', 'argument.unknown', 'argument.templateType', 'arguments.count']),
		);
	}

	/**
	 * @return Generator<string, array{string, string, list<string>}>
	 */
	public function provideCalls(): Generator
	{
		$name = static fn (int $line, string $title): string => $line
			. ' argument.type Parameter #1 $name of ' . $title . ' expects int|object|string, string|null given.';
		$form = static fn (int $line, string $title): string => $line
			. ' argument.type Parameter #1 $form of ' . $title . ' expects Nette\Forms\Form, string|null given.';

		yield 'a form' => [
			'string|null',
			"{form \$n}{/form}\n{formContext \$n}{/formContext}\n<form n:name=\"\$n\"></form>\n",
			[$form(2, '{form}'), $form(3, '{formContext}'), $form(4, 'n:name')],
		];

		yield 'a control by a tag' => [
			'string|null',
			"{form f}\n{input \$n}\n{input \$n class => a}\n{input \$n:}\n{inputError \$n}\n{/form}\n",
			[
				$name(3, '{input}'),
				$name(4, '{input}'),
				$name(5, '{input}'),
				$name(6, '{inputError}'),
			],
		];

		yield 'a control by an attribute' => [
			'string|null',
			"{form f}\n<input n:name=\"\$n\">\n<input n:name=\"\$n:a\" class=\"a\">\n"
				. "<select n:name=\"\$n\"></select>\n<textarea n:name=\"\$n\"></textarea>\n"
				. "<button n:name=\"\$n\">a</button>\n<label n:name=\"\$n\"></label>\n"
				. "<label n:name=\"\$n:a\">a</label>\n{/form}\n",
			array_map(static fn (int $line): string => $name($line, 'n:name'), range(3, 9)),
		];

		yield 'the tags of one line' => [
			'string|null',
			"{form f}\n{label \$n /}{label \$n}a{/label}{label \$n:a /}{input \$n}<input n:name=\"\$n\">{inputError \$n}\n{/form}\n",
			[$name(3, 'n:name'), $name(3, '{inputError}'), $name(3, '{input}'), $name(3, '{label}'), $name(3, '{label}'), $name(3, '{label}')],
		];

		yield 'a container' => [
			'string|null',
			"{form f}\n{formContainer \$n}{/formContainer}\n<b n:formContainer=\"\$n\"></b>\n{/form}\n",
			[$name(3, '{formContainer}'), $name(4, 'n:formContainer')],
		];

		yield 'a component and a link' => [
			'string|null',
			"{control \$n}\n{link \$n}\n<a n:href=\"\$n\"></a>\n{plink \$n}\n{=isModuleCurrent(\$n)}\n"
				. "{=isLinkCurrent('a', b: 1)}\n",
			[
				'2 argument.type Parameter #1 $name of {control} expects object|string, string|null given.',
				'3 argument.type Parameter #1 $destination of {link} expects string, string|null given.',
				'4 argument.type Parameter #1 $destination of n:href expects string, string|null given.',
				'5 argument.type Parameter #1 $destination of {plink} expects string, string|null given.',
				'6 argument.type Parameter #1 $module of function isModuleCurrent expects string, string|null given.',
				'7 argument.unknown Unknown parameter $b in call to function isLinkCurrent.',
			],
		];

		yield 'classes' => [
			'array<int, string>',
			"<b n:class=\"\$n\"></b>\n",
			[
				'2 argument.type Parameter #1 $classes of n:class expects array<int|string, bool|string|null>, '
					. 'array<int, array<int, string>> given.',
			],
		];

		yield 'a template and a block' => [
			'string|null',
			"{include \$n}\n{sandbox \$n}\n{ifset block \$n}a{/ifset}\n",
			[
				'2 argument.type Parameter #1 $name of {include} expects string, string|null given.',
				'3 argument.type Parameter #1 $name of {sandbox} expects string, string|null given.',
				'4 argument.type Parameter #1 $name of {ifset} expects string, string|null given.',
			],
		];

		$strings = InstalledVersionsGuard::latteLine() === '3.0' ? 'array' : 'array<string>';

		yield 'a filter' => [
			'mixed',
			"{='a'|truncate: 1, 'b', 3}\n{='a'|slice}\n{='a'|repeat: 'b'}\n{='a'|bytes: 'b'}\n{='a'|repeat}\n"
				. "{='a'|striptags: 1}\n{='a'|replace: \$n, \$n|noescape}\n",
			[
				'2 arguments.count |truncate invoked with 4 parameters, 2-3 required.',
				'3 arguments.count |slice invoked with 1 parameter, 2-4 required.',
				'4 argument.type Parameter #2 $count of |repeat expects int, string given.',
				'5 argument.type Parameter #1 $bytes of |bytes expects float, string given.',
				'5 argument.type Parameter #2 $precision of |bytes expects int, string given.',
				'6 arguments.count |repeat invoked with 1 parameter, 2 required.',
				'7 arguments.count |striptags invoked with 2 parameters, 1 required.',
				"8 argument.type Parameter #2 \$search of |replace expects $strings|string, mixed given.",
				"8 argument.type Parameter #3 \$replace of |replace expects $strings|string|null, mixed given.",
			],
		];
	}

	/**
	 * @group latte3
	 */
	public function testAFilterWithTypesAndNamedArguments(): void
	{
		$this->project->write(
			'src/a.latte',
			"{varType mixed \$n}\n{='a'|truncate: 'b'}\n{='a'|date: 'b', nope: 1}\n{\$n|limit: 1}\n{=clamp(1)}\n",
		);

		$limit = InstalledVersionsGuard::latteLine() === '3.0'
			? []
			: [
				'4 argument.templateType Unable to resolve the template type TValue in call to |limit',
				'4 argument.type Parameter #1 $value of |limit expects iterable|string, mixed given.',
			];

		self::assertSame(
			[
				'2 argument.type Parameter #2 $length of |truncate expects int, string given.',
				'3 argument.unknown Unknown parameter $nope in call to |date.',
				...$limit,
				'5 arguments.count Function clamp invoked with 1 parameter, 3 required.',
			],
			$this->analyse(['argument.type', 'argument.unknown', 'argument.templateType', 'arguments.count']),
		);
	}

	/**
	 * @group latte2
	 */
	public function testALabelWhichLatteCompilesWithoutItsLine(): void
	{
		$this->project->write(
			'src/a.latte',
			"{varType string|null \$n}\n{form f}\n<b n:label=\"\$n\">a</b>\n{/form}\n",
		);

		$findings = $this->analyse(['argument.type']);
		self::assertCount(1, $findings);
		self::assertStringContainsString('Parameter #1 $name of n:label expects', $findings[0]);
	}

	/** A helper of Latte the author calls is named as written. */
	public function testAHelperTheTemplateCallsItself(): void
	{
		$class = strncmp((string) InstalledVersions::getVersion('latte/latte'), '2', 1) === 0
			? 'Latte\Runtime\Filters'
			: 'Latte\Essential\Filters';
		$this->project->write('src/a.latte', "{=\\$class::substring('a', 'b')}\n");

		self::assertSame(
			["1 Parameter #2 \$start of static method $class::substring()"],
			array_map(
				static fn (string $finding): string => (string) preg_replace(
					'~ argument\.type (.+\(\)).*~',
					' $1',
					$finding,
				),
				$this->analyse(['argument.type']),
			),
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
				(preg_match(self::COMPILED_NAME, $text) === 1 || preg_match(self::HELPER_NAME, $text) === 1)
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
