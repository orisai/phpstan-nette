<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Nette\Utils\FileSystem;
use OriPhpstan\Trace\Support\FileHashes;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function array_intersect_key;
use function array_replace;
use function array_slice;
use function dirname;
use function ksort;
use function preg_match_all;
use function sprintf;
use function str_replace;
use function substr_count;
use function ucfirst;
use const PREG_SET_ORDER;

/**
 * An edited PHPDoc of another file re-types what a control hands to its template as a clean analysis does, one control
 * and one other file per tag; compared without the PHPDocs, each of them stays as it was.
 */
final class PhpDocInvalidationTest extends LatteInvalidationMatrixCase
{

	/** The members of the other file, the statements giving $value, the tag before and after the edit. */
	private const Declared = [
		'return' => ['/** @return %s */ public static function get() { return self::any(); }', '$value = %s::get();', 'int', 'string'],
		'phpstanReturn' => ["/**\n\t * @return mixed\n\t * @phpstan-return %s\n\t */\n\tpublic static function get() { return self::any(); }", '$value = %s::get();', 'int', 'string'],
		'param' => ["/**\n\t * @template R\n\t * @param callable(%s): R \$map\n\t * @return R\n\t */\n\tpublic static function get(callable \$map) { return \$map(self::any()); }", '$value = %s::get(static fn ($given) => $given);', 'int', 'string'],
		'template' => ["/**\n\t * @template B of %s\n\t * @param B|null \$of\n\t * @return B\n\t */\n\tpublic static function get(\$of = null) { return self::any(); }", '$value = %s::get();', 'int', 'string'],
		'paramOut' => ['/** @param-out %s $out */ public static function get(&$out): void { $out = self::any(); }', '%s::get($value);', 'int', 'string'],
		'throws' => ['/** @throws %s */ public static function get(): void { self::any(); }', 'try { %s::get(); $value = 1; } catch (\RuntimeException $e) { $value = true; }', 'void', '\RuntimeException'],
		'assert' => ['/** @phpstan-assert %s $given */ public static function get($given): void { self::any(); }', '$value = %1$s::any(); %1$s::get($value);', 'int', 'string'],
		'pure' => ["/**\n\t * @phpstan-%s\n\t * @return int|null\n\t */\n\tpublic static function get() { return self::any(); }", '$value = true; if (%1$s::get() !== null) { $value = %1$s::get(); }', 'pure', 'impure'],
		'property' => ['/** @var %s */ public static $member;', '$value = %s::$member;', 'int', 'string'],
		'phpstanProperty' => ['/** @phpstan-var %s */ public static $member;', '$value = %s::$member;', 'int', 'string'],
		'constant' => ['/** @var %s */ public const MEMBER = 1;', '$object = new %s(); $value = $object::MEMBER;', 'int', 'int|string'],
	];

	private const DeclaredOfTheClass = [
		'magicProperty' => ['@property %s $member', '$value = (new %s())->member;', 'int', 'string'],
		'magicMethod' => ['@method static %s get()', '$value = %s::get();', 'int', 'string'],
		'classTemplate' => ['@template T of %s', '$value = (new %s())->generic;', 'int', 'string'],
		'typeAlias' => ['@phpstan-type Alias %s', '$value = (new %s())->aliased;', 'int', 'string'],
	];

	/** Edits of the other file that change no type. */
	private const Same = [
		'reflectedBody' => ['/** @return int */ public static function get() { /** @var %s $value */ $value = self::any(); return $value; }', 'int', '1'],
		'layout' => ['/**%s@return int */ public static function get() { return self::any(); }', ' ', "\n\t *   "],
	];

	/** The body of the other file handing $value to the template, before and after the edit. */
	private const Walked = [
		'var' => ['/** @var %s $value */ $value = self::any();', 'int', 'string'],
		'phpstanVar' => ['/** @phpstan-var %s $value */ $value = self::any();', 'int', 'string'],
		'closure' => ['$value = (static function () { /** @var %s $inner */ $inner = self::any(); return $inner; })();', 'int', 'string'],
		'assertion' => ['$value = self::any(); assert(is_%s($value));', 'int', 'string'],
	];

	private const Undefined = 'echo $undefined;';

	private const Ignored = self::Undefined . ' // @phpstan-ignore variable.undefined';

	public function testAnEditedPhpDocOfAnotherFileReTypesTheValuesAsACleanAnalysisDoes(): void
	{
		$scenario = $this->newScenario('phpdoc');
		$scenarios = [
			$scenario,
			$this->newScenario('phpdoc-declarations')->prepend($this->sabotaged(
				'DeclarationDigest',
				'if ($id === T_WHITESPACE || $id === T_COMMENT) {',
				'if ($id === T_WHITESPACE || $id === T_COMMENT || $id === T_DOC_COMMENT) {',
			)),
			$this->newScenario('phpdoc-content')->prepend($this->sabotaged(
				'FileHashes',
				'(string) @sha1_file($file)',
				'sha1((string) preg_replace(\'~/\*\*.*?\*/|is_(int|string)~s\', \'\', (string) file_get_contents($file)))',
			)),
		];

		try {
			$before = [];
			$after = [];
			foreach ($scenarios as $of) {
				$this->seed($of);
				$this->write($of, false);
				$before[] = $of->settle()->getErrorText();
				$this->write($of, true);
				$after[] = $of->settle()->getErrorText();
			}

			self::assertSame($after[0], $scenario->cold()->getErrorText(), 'the stores kept alone');
			self::assertSame($after[0], $scenario->pristine()->getErrorText(), 'a clean analysis');

			$declared = self::expected(self::Declared + self::DeclaredOfTheClass, 'Doc');
			$walked = self::expected(self::Walked, 'Walked');
			$same = ['SameLayout' => 'int', 'SameReflectedBody' => 'int'];
			self::assertSame($declared[0] + $same + $walked[0], self::types($before[0]));
			self::assertSame($declared[1] + $same + $walked[1], self::types($after[0]));

			self::assertSame(
				$declared[0] + $same + $walked[1],
				self::types($after[1]),
				'the declarations compared without their PHPDocs',
			);
			// The scope pass typing the closure is keyed by the text of the body around it.
			self::assertSame(
				array_replace($walked[0], ['WalkedClosure' => 'string']),
				array_intersect_key(self::types($after[2]), $walked[0]),
				'the read bodies compared without their PHPDocs',
			);

			self::assertSame(['IgnoredBefore.php'], self::undefinedIn($after[0]));
			self::assertSame(['IgnoredAfter.php'], self::undefinedIn($before[0]));
		} finally {
			foreach ($scenarios as $of) {
				$of->cleanup();
			}
		}
	}

	/**
	 * @param array<string, non-empty-list<string>> $edits
	 * @return array{array<string, string>, array<string, string>} by template, before and after the edit
	 */
	private static function expected(array $edits, string $prefix): array
	{
		$expected = [[], []];
		foreach ($edits as $name => $edit) {
			$template = $prefix . ucfirst($name);
			[$expected[0][$template], $expected[1][$template]] = [
				'throws' => ['int', 'int|true'],
				'pure' => ['int|true', 'int|true|null'],
			][$name] ?? array_slice($edit, -2);
		}

		ksort($expected[0]);
		ksort($expected[1]);

		return $expected;
	}

	/**
	 * @return list<string>
	 */
	private static function undefinedIn(string $errors): array
	{
		preg_match_all('~^(\S+):\d+ :: variable\.undefined ~m', $errors, $matches);

		return $matches[1];
	}

	private function write(InvalidationScenario $scenario, bool $edited): void
	{
		foreach (self::Declared as $name => [$member, $use, $before, $after]) {
			$class = 'Doc' . ucfirst($name);
			$scenario->write("$class.php", self::otherSource('', $class, sprintf($member, $edited ? $after : $before)));
			$scenario->write("Box$class.php", self::boxSource($class, sprintf($use, $class)));
			$scenario->write("$class.latte", "{\$value->x}\n");
		}

		foreach (self::DeclaredOfTheClass as $name => [$tag, $use, $before, $after]) {
			$class = 'Doc' . ucfirst($name);
			$scenario->write("$class.php", self::otherSource(
				"/**\n * " . sprintf($tag, $edited ? $after : $before) . "\n */\n",
				$class,
				($name === 'classTemplate' ? "/** @var T */ public \$generic;\n\n\t" : '')
				. ($name === 'typeAlias' ? "/** @var Alias */ public \$aliased;\n\n\t" : '')
				. "/** @return mixed */ public function __get(string \$name) { return 1; }\n\n\t"
				. '/** @return mixed */ public static function __callStatic(string $name, array $arguments) { return 1; }',
			));
			$scenario->write("Box$class.php", self::boxSource($class, sprintf($use, $class)));
			$scenario->write("$class.latte", "{\$value->x}\n");
		}

		foreach (self::Same as $name => [$member, $before, $after]) {
			$class = 'Same' . ucfirst($name);
			$scenario->write("$class.php", self::otherSource('', $class, sprintf($member, $edited ? $after : $before)));
			$scenario->write("Box$class.php", self::boxSource($class, "\$value = $class::get();"));
			$scenario->write("$class.latte", "{\$value->x}\n");
		}

		foreach (['IgnoredBefore' => !$edited, 'IgnoredAfter' => $edited] as $class => $ignored) {
			$scenario->write("$class.php", self::otherSource(
				'',
				$class,
				"public static function fill(\\Nette\\Bridges\\ApplicationLatte\\Template \$template): void\n\t{\n\t\t"
				. ($ignored ? self::Ignored : self::Undefined) . "\n\t\t\$template->value = new \\stdClass();\n\t}",
			));
			$scenario->write("Box$class.php", self::boxSource($class, "$class::fill(\$this->template);", false));
			$scenario->write("$class.latte", "{\$value->x}\n");
		}

		foreach (self::Walked as $name => [$body, $before, $after]) {
			$class = 'Walked' . ucfirst($name);
			$scenario->write("$class.php", self::otherSource(
				'',
				$class,
				"public static function fill(\\Nette\\Bridges\\ApplicationLatte\\Template \$template): void\n\t{\n\t\t"
				. sprintf($body, $edited ? $after : $before) . "\n\t\t\$template->value = \$value;\n\t}",
			));
			$scenario->write("Box$class.php", self::boxSource($class, "$class::fill(\$this->template);", false));
			$scenario->write("$class.latte", "{\$value->x}\n");
		}
	}

	private static function otherSource(string $phpDoc, string $class, string $member): string
	{
		return "<?php declare(strict_types = 1);\n\n{$phpDoc}class $class\n{\n\n\t$member\n\n"
			. "\t/** @return mixed */\n\tpublic static function any()\n\t{\n\t\treturn json_decode('1');\n\t}\n\n}\n";
	}

	private static function boxSource(string $class, string $statements, bool $assigned = true): string
	{
		return "<?php declare(strict_types = 1);\n\n/**\n * @property-read \\Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template\n */\n"
			. "final class Box$class extends \\Nette\\Application\\UI\\Control\n{\n\n\tpublic function render(): void\n\t{\n\t\t$statements\n"
			. ($assigned ? "\t\t\$this->template->value = \$value;\n" : '')
			. "\t\t\$this->template->render(__DIR__ . '/$class.latte');\n\t}\n\n}\n";
	}

	/**
	 * @return array<string, string> by template, the type of its variable
	 */
	private static function types(string $errors): array
	{
		preg_match_all(
			'~^(\w+)\.latte:1 :: \S+ :: Cannot access property \$x on (.+)\.$~m',
			$errors,
			$matches,
			PREG_SET_ORDER,
		);
		$types = [];
		foreach ($matches as $match) {
			$types[$match[1]] = $match[2];
		}

		ksort($types);

		return $types;
	}

	/**
	 * @param string $class a class of the core's support code
	 */
	private function sabotaged(string $class, string $code, string $replacement): string
	{
		$source = FileSystem::read(
			dirname((string) (new ReflectionClass(FileHashes::class))->getFileName()) . "/$class.php",
		);
		self::assertSame(1, substr_count($source, $code));
		$file = TempDirectory::inProject('phpdoc-sabotaged') . '/Sabotaged.php';
		FileSystem::write($file, str_replace($code, $replacement, $source));

		return $file;
	}

}
