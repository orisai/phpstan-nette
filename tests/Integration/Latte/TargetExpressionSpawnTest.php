<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_keys;
use function array_merge;
use function basename;
use function explode;
use function implode;
use function in_array;
use function ksort;
use function sort;
use function sprintf;
use function strncmp;
use function substr;
use const PHP_VERSION_ID;

/**
 * The target of a tag is read as the expression Latte compiles it to.
 */
final class TargetExpressionSpawnTest extends BaseTestCase
{

	/** Judged as the file part.latte. */
	private const KNOWN = ['includeMissingVariable'];

	/** Judged as part.latte or other.latte. */
	private const EITHER = ['includePossiblyMissingVariable'];

	/** Judged as part.latte or a file there is none of. */
	private const EITHER_MISSING = ['includePossiblyMissingVariable', 'possiblyUnknownInclude'];

	private const MISSING = ['unknownInclude'];

	private const RUNTIME = ['dynamicInclude'];

	private const DECLARED = '{templateType PageTemplate}';

	private ScratchProject $project;

	/** @var array<string, mixed> */
	private array $latte = ['enabled' => true];

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('target-expression');
		$this->project->write('src/classes.php', <<<'PHP'
<?php declare(strict_types = 1);

const PART_FILE = 'part.latte';

/** @return 'part.latte' */
function partFile(): string
{
	return 'part.latte';
}

function anyFile(): string
{
	return 'part.latte';
}

final class Paths
{

	public const PART = 'part.latte';

	public const PREFIX = 'pa';

	/** @return 'part.latte'|'gone.latte' */
	public static function part(): string
	{
		return 'part.latte';
	}

}

final class PageTemplate extends Nette\Bridges\ApplicationLatte\Template
{

	public View $view;

	/** @var 'part.latte'|'other.latte' */
	public string $either;

	public string $file;

	/** @var array{a: Paths::PART} */
	public array $files;

	public bool $flag;

}

final class View
{

	/** @var 'part.latte' */
	public string $file = 'part.latte';

	/** @return 'part.latte'|'other.latte' */
	public function file(): string
	{
		return $this->file;
	}

	public function anyFile(): string
	{
		return $this->file;
	}

}

PHP);
		$this->write('part', '{varType int $given}{$given}');
		$this->write('other', 'other');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testEveryFormOfAnExpression(): void
	{
		$isLatte3 = InstalledVersionsGuard::latteMajor() === 3;
		// Latte 2 compiles an expression without parentheses, spaces and quotes to a text.
		$unlessText = static fn (array $expected): array => $isLatte3 ? $expected : self::MISSING;
		$forms = [
			'part.latte' => self::KNOWN,
			'./part.latte' => self::KNOWN,
			'gone.latte' => self::MISSING,
			"'part.latte'" => self::KNOWN,
			'"part.latte"' => self::KNOWN,
			"'part' . '.latte'" => self::KNOWN,
			'Paths::PART' => self::KNOWN,
			'\Paths::PART' => self::KNOWN,
			"Paths::PREFIX . 'rt.latte'" => self::KNOWN,
			'(\PART_FILE)' => self::KNOWN,
			'\PART_FILE' => $unlessText(self::KNOWN),
			'$view->file' => self::KNOWN,
			"\$files['a']" => self::KNOWN,
			'$either' => self::EITHER,
			'$view->file()' => self::EITHER,
			'$file' => self::RUNTIME,
			'$view->anyFile()' => self::RUNTIME,
			'(partFile())' => self::KNOWN,
			'partFile()' => $unlessText(self::KNOWN),
			'(anyFile())' => self::RUNTIME,
			"sprintf('%s.latte', 'part')" => self::KNOWN,
			"trim('part.latte')" => self::RUNTIME,
			'(Paths::part())' => self::EITHER_MISSING,
			'Paths::part()' => $unlessText(self::EITHER_MISSING),
			"\$flag ? 'part.latte' : 'other.latte'" => self::EITHER,
			"(\$flag ? Paths::PART : 'gone.latte')" => self::EITHER_MISSING,
			"\$file ?? 'part.latte'" => self::RUNTIME,
		];
		if (PHP_VERSION_ID >= 80_000) {
			$forms["(match(\$flag) {true => 'part.latte', default => 'other.latte'})"] = self::EITHER;
		}

		if (PHP_VERSION_ID >= 80_100) {
			$this->project->write(
				'src/File.php',
				"<?php declare(strict_types = 1);\n\nenum File: string\n{\n\n\tcase Part = 'part.latte';\n\n}\n",
			);
			$forms['(File::Part->value)'] = self::KNOWN;
			$forms['File::Part->value'] = $unlessText(self::KNOWN);
		}

		self::assertSame($forms, $this->findings('{include %s}', $forms));
	}

	/**
	 * @dataProvider provideTags
	 */
	public function testEveryTag(string $tag, string $runtime = 'dynamicInclude', string $word = 'unknownInclude'): void
	{
		$forms = [
			'part.latte' => self::KNOWN,
			'Paths::PART' => self::KNOWN,
			'PART_FILE' => [$word],
			'$view->file' => self::KNOWN,
			'(partFile())' => self::KNOWN,
			"\$flag ? 'part.latte' : 'gone.latte'" => self::EITHER_MISSING,
			'$file' => [$runtime],
		];
		self::assertSame($forms, $this->findings($tag, $forms));
	}

	/**
	 * @return iterable<string, array{0: string, 1?: string, 2?: string}>
	 */
	public static function provideTags(): iterable
	{
		yield 'include file' => ['{include file %s}'];
		yield 'extends' => ['{extends %s}', 'dynamicExtends'];
		yield 'layout' => ['{layout %s}', 'dynamicExtends'];
		yield 'embed' => ['{embed file %s}{/embed}'];
		yield 'sandbox' => ['{sandbox %s}'];
		yield 'import' => ['{import %s}'];
	}

	public function testAFunctionRegisteredInLatteIsNotThePhpOneOfItsName(): void
	{
		$this->project->write('engine.php', <<<'PHP'
<?php declare(strict_types = 1);

$engine = new Latte\Engine();
$engine->addFunction('partFile', static fn (): string => 'other.latte');

return $engine;

PHP);
		$this->latte['engineLoader'] = $this->project->path('engine.php');

		self::assertSame(
			['(partFile())' => self::RUNTIME, '(trim(partFile()))' => self::RUNTIME],
			$this->findings('{include %s}', ['(partFile())' => self::RUNTIME, '(trim(partFile()))' => self::RUNTIME]),
		);
	}

	public function testMoreStringsThanTheCapAreNotListed(): void
	{
		$cases = [];
		for ($i = 0; $i <= 64; $i++) {
			$cases[] = "'f$i.latte'";
		}

		$this->named(implode('|', $cases));
		$this->write('page', '{varType Named $named}{include $named->file()}');

		self::assertContains('dynamicInclude', $this->analyse()['page']);
	}

	public function testATextOfLatte2IsSaidToBeOne(): void
	{
		if (InstalledVersionsGuard::latteMajor() === 3) {
			self::markTestSkipped('Latte 3 compiles the target to the expression.');
		}

		$this->write('page', '{include partFile()}');

		self::assertSame(
			'Latte 2 reads the target as text. Write it in parentheses to have it evaluated: {include (partFile())}.',
			$this->tipOf('page'),
		);
	}

	public function testAChangeOfTheExpressionReachesBothTemplatesOnAWarmRun(): void
	{
		$this->project->write('src/Page.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Page extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/page.latte');
		$template->render();
	}

}

PHP);
		$this->write('page', '{varType Named $named}{include $named->file()}');
		$this->named("'part.latte'");
		self::assertSame(['other' => ['orphanTemplate'], 'page' => ['includeMissingVariable']], $this->analyse());

		$this->named("'other.latte'");
		self::assertSame(['part' => ['orphanTemplate']], $this->analyse());

		$this->named('string');
		self::assertSame(
			['other' => ['orphanTemplate'], 'page' => ['dynamicInclude'], 'part' => ['orphanTemplate']],
			$this->analyse(),
		);
	}

	private function named(string $type): void
	{
		$this->project->write(
			'src/Named.php',
			"<?php declare(strict_types = 1);\n\ninterface Named\n{\n\n\t/** @return $type */\n\tpublic function file(): string;\n\n}\n",
		);
	}

	private function write(string $name, string $source): void
	{
		$this->project->write("src/$name.latte", $source . "\n");
	}

	/**
	 * @param array<string, list<string>> $forms
	 * @return array<string, list<string>>
	 */
	private function findings(string $tag, array $forms): array
	{
		$names = [];
		foreach (array_keys($forms) as $i => $form) {
			$names["form$i"] = $form;
			$this->write("form$i", self::DECLARED . sprintf($tag, $form));
		}

		$found = $this->analyse();
		$findings = [];
		foreach ($names as $name => $form) {
			$findings[$form] = [];
			foreach ($found[$name] ?? [] as $identifier) {
				if (!in_array($identifier, ['orphanTemplate', 'deprecated', 'disabledSandbox'], true)) {
					$findings[$form][] = $identifier;
				}
			}
		}

		return $findings;
	}

	/**
	 * @return array<string, list<string>> by the template, the identifiers of the findings of this library
	 */
	private function analyse(): array
	{
		$findings = [];
		foreach ($this->messages() as $message) {
			$identifier = (string) $message['identifier'];
			if (strncmp($identifier, 'orisai.nette.latte.', 19) === 0) {
				$findings[basename($message['file'], '.latte')][] = substr($identifier, 19);
			}
		}

		foreach ($findings as $name => $identifiers) {
			sort($identifiers);
			$findings[$name] = $identifiers;
		}

		ksort($findings);

		return $findings;
	}

	private function tipOf(string $name): ?string
	{
		foreach ($this->messages() as $message) {
			if (
				$message['identifier'] === 'orisai.nette.latte.unknownInclude'
				&& basename($message['file'], '.latte') === $name
			) {
				return explode(
					"\n",
					(string) $this->project->tipOf($message['file'], $message['line'], $message['message']),
				)[0];
			}
		}

		return null;
	}

	/**
	 * @return list<array{file: string, line: int, message: string, identifier: string|null}>
	 */
	private function messages(): array
	{
		$result = $this->project->analyse(
			array_merge(ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES, [
				'fileExtensions' => ['php', 'latte'],
				'projectType' => 'closed',
				'phpVersion' => PHP_VERSION_ID,
				'orisai' => ['nette' => ['latte' => $this->latte]],
			]),
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		return $result['messages'];
	}

}
