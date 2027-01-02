<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Tracing;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\SplitRuns;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function array_keys;
use function array_map;
use function implode;
use function is_file;
use function preg_replace;
use function var_export;

/**
 * No file of the analysed project is run, though its autoloader could load every class: what PHP cannot compile is an
 * ordinary finding of PHPStan and every other finding stays.
 */
final class LoadedClassesSpawnTest extends BaseTestCase
{

	private const PROJECT = [
		'BaseTemplate.php' => <<<'PHP'
			class BaseTemplate extends \Nette\Bridges\ApplicationLatte\Template
			{
				public function measure(int $length): void
				{
				}
			}
			PHP,
		'Level.php' => <<<'PHP'
			final class Level
			{
				public const DEFAULT = self::LOW;
				public const LOW = 'low';
			}
			PHP,
		'ItemControl.php' => <<<'PHP'
			/**
			 * @property-read ItemTemplate $template
			 */
			class ItemControl extends \Nette\Application\UI\Control
			{
				public function render(): void
				{
					$this->template->title = 'a';
					$this->template->setFile(__DIR__ . '/item.latte');
					$this->template->render();
				}
			}
			PHP,
		'OtherControl.php' => <<<'PHP'
			/**
			 * @property-read ItemTemplate $template
			 */
			class OtherControl extends \Nette\Application\UI\Control
			{
				public function render(): void
				{
					$this->template->title = 'b';
					$this->template->setFile(__DIR__ . '/item.latte');
					$this->template->render();
				}
			}
			PHP,
		'item.latte' => "{templateType App\\ItemTemplate}\n{\$title|shout}{\$control->nowhere()}{\$absent}\n",
	];

	private const TEMPLATE_MEMBERS = <<<'PHP'
			public ItemControl|OtherControl $control;
			public \Nette\Security\User $user;
			public array $flashes = [Level::DEFAULT];
			/** @var Number|null */
			public $number = Level::LOW;
			public string $title;

			/** @filter */
			#[\Latte\Attributes\TemplateFilter]
			public function shout(string $text): string
			{
				return $text;
			}
		PHP;

	/**
	 * @param string|null $finding identifier of what PHPStan reports of the declaration
	 *
	 * @dataProvider declarations
	 */
	public function testNoFileOfTheProjectRuns(string $template, ?string $finding): void
	{
		$directory = TempDirectory::inProject('loaded-classes');
		$log = $directory . '/loaded.log';
		$files = $this->write($directory, $log, self::PROJECT + ['ItemTemplate.php' => $template]);
		$runs = new SplitRuns(
			__DIR__ . '/loaded-classes.neon',
			$files,
			$directory . '/tmp',
			['bootstrapFiles' => [$directory . '/autoload.php']],
		);

		$first = $runs->dealt(2, 1);
		$findings = implode("\n", $first);
		self::assertStringContainsString('Undefined variable: $absent', $findings);
		self::assertStringContainsString('nowhere()', $findings);
		self::assertStringNotContainsString('shout', $findings);
		if ($finding !== null) {
			self::assertStringContainsString(' :: ' . $finding . ' :: ', $findings);
		}

		self::assertSame($first, $runs->dealt(2, 1));
		self::assertSame($first, $runs->inOneProcess());
		self::assertSame('', is_file($log) ? FileSystem::read($log) : '');
	}

	/**
	 * @return array<string, array{string, string|null}>
	 */
	public function declarations(): array
	{
		$members = self::TEMPLATE_MEMBERS;

		return [
			'a class PHP compiles' => ["class ItemTemplate extends BaseTemplate\n{\n$members\n}", null],
			'an incompatible method' => [
				"class ItemTemplate extends BaseTemplate\n{\n$members\n"
				. "\tpublic function measure(string \$length): void\n\t{\n\t}\n}",
				'method.childParameterType',
			],
			'a method declared twice' => [
				"class ItemTemplate extends BaseTemplate\n{\n$members\n"
				. "\tpublic function once(): void\n\t{\n\t}\n\tpublic function once(): void\n\t{\n\t}\n}",
				'class.duplicateMethod',
			],
			'a class declared twice' => [
				"class ItemTemplate extends BaseTemplate\n{\n$members\n}\nclass ItemTemplate\n{\n}",
				'class.nameInUse',
			],
			'an abstract method not implemented' => [
				"class ItemTemplate extends BaseTemplate implements \\Countable\n{\n$members\n}",
				'method.abstract',
			],
			'a final parent' => [
				"final class Closed extends BaseTemplate\n{\n}\nclass ItemTemplate extends Closed\n{\n$members\n}",
				'class.extendsFinal',
			],
			'an exit before the class' => ["exit(3);\nclass ItemTemplate extends BaseTemplate\n{\n$members\n}", null],
		];
	}

	/**
	 * @param array<string, string> $sources
	 * @return list<string>
	 */
	private function write(string $directory, string $log, array $sources): array
	{
		$logged = var_export($log, true);
		foreach ($sources as $name => $source) {
			$isPhp = (string) preg_replace('~^.*\.~', '', $name) === 'php';
			FileSystem::write(
				$directory . '/' . $name,
				$isPhp
					? "<?php declare(strict_types = 1);\n\nnamespace App;\n\n"
						. "\\file_put_contents($logged, __FILE__ . \"\\n\", \\FILE_APPEND);\n\n$source\n"
					: $source,
			);
		}

		// Composer's loader: PHPStan calls one a bootstrap file registers for the classes it looks for.
		FileSystem::write(
			$directory . '/autoload.php',
			<<<'PHP'
				<?php
				foreach (Composer\Autoload\ClassLoader::getRegisteredLoaders() as $loader) {
					$loader->addPsr4('App\\', __DIR__);
				}

				PHP,
		);

		return array_map(
			static fn (string $name): string => $directory . '/' . $name,
			array_keys($sources),
		);
	}

}
