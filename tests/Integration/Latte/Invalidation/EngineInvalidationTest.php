<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function dirname;
use function is_file;

// Filters, functions and Latte 2 macros configured on the engine the engine loader returns. The
// loader and the classes it registers sit outside the analysed paths, so only the harvest salt
// carries their edits: an edit of the engine re-analyses every template, an edit of a callable's
// declaring file only the templates calling it.
final class EngineInvalidationTest extends LatteInvalidationMatrixCase
{

	private const StaticCallables = "\$engine->addFilter('fmt', ['ScratchEngineHelpers', 'fmt']);\n"
		. "\$engine->addFunction('money', ['ScratchEngineHelpers', 'money']);\n";

	public function testEngineFilterAndFunctionRetypedRemovedAndRestored(): void
	{
		$this->assertScenario(
			'engine-callables',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeEngineLoader(
						$scenario,
						"\$engine->addFilter('fmt', static fn (string \$v): string => \$v);\n"
						. "\$engine->addFunction('money', ['ScratchEngineHelpers', 'money']);\n",
					),
					'expect' => [self::staticArgumentError(2, 'money')],
					'reanalysed' => ['eng/a.latte', 'shared.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeEngineLoader(
						$scenario,
						"\$engine->addFilter('fmt', static fn (string \$v): string => \$v);\n"
						. "\$engine->addFunction('money', static fn (string \$v): string => \$v);\n",
					),
					'expect' => [],
					'reanalysed' => ['eng/a.latte', 'shared.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeEngineLoader($scenario, ''),
					'expect' => [
						"eng/a.latte:1 :: orisai.nette.latte.unknownFilter :: Unknown Latte filter 'fmt'.",
						'eng/a.latte:2 :: function.notFound :: Function money not found.',
					],
					'reanalysed' => ['eng/a.latte', 'shared.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeEngineLoader(
						$scenario,
						self::StaticCallables,
					),
					'expect' => self::seedErrors(false),
					'reanalysed' => ['eng/a.latte', 'shared.latte'],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write('EngControl.php', $this->controlSource('EngControl', null, 'eng/a.latte'));
				$scenario->write('eng/a.latte', "{='x'|fmt}\n{=money('y')}\n");
			},
			self::seedErrors(false),
		);
	}

	public function testDeclaringFileOfAnEngineFilterEditedReanalysesOnlyItsTemplates(): void
	{
		$this->assertScenario(
			'engine-declaring-file',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeHelpers($scenario, 'string'),
					'expect' => [self::orphan(), self::staticArgumentError(2, 'money')],
					'reanalysed' => ['eng/a.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeHelpers($scenario, 'int'),
					'expect' => self::seedErrors(),
					'reanalysed' => ['eng/a.latte'],
				],
			],
			static fn (InvalidationScenario $scenario) => $scenario->write(
				'eng/a.latte',
				"{='x'|fmt}\n{=money('y')}\n",
			),
			self::seedErrors(),
		);
	}

	/**
	 * @group latte2
	 */
	public function testLatte2MacroRemovedFromTheEngineMacroSetAndAddedBack(): void
	{
		$this->assertScenario(
			'engine-macros',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeMacros($scenario, 'other'),
					'expect' => [
						self::orphan(),
						"eng/a.latte:1 :: orisai.nette.latte.unknownMacro :: Unknown Latte macro or attribute 'probe'.",
					],
					'reanalysed' => ['eng/a.latte', 'shared.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => self::writeMacros($scenario, 'probe'),
					'expect' => [self::orphan()],
					'reanalysed' => ['eng/a.latte', 'shared.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				self::writeMacros($scenario, 'probe');
				self::writeEngineLoader(
					$scenario,
					"require_once __DIR__ . '/ScratchEngineMacros.php';\n"
					. "\$engine->onCompile[] = static function (Latte\\Engine \$engine): void {\n"
					. "\tScratchEngineMacros::install(\$engine->getCompiler());\n"
					. "};\n",
				);
				$scenario->write('eng/a.latte', "{probe}\n");
			},
			[self::orphan()],
		);
	}

	protected function scratchParameters(string $scratchDir): array
	{
		if (!is_file($scratchDir . '/ScratchEngineHelpers.php')) {
			FileSystem::write($scratchDir . '/ScratchEngineHelpers.php', self::helpersSource('int'));
		}

		if (!is_file($scratchDir . '/engine-loader.php')) {
			self::writeLoaderFile($scratchDir, self::StaticCallables);
		}

		return ['orisai.nette.latte.engineLoader' => $scratchDir . '/engine-loader.php'];
	}

	private static function writeEngineLoader(InvalidationScenario $scenario, string $body): void
	{
		self::writeLoaderFile($scenario->getScratchDir(), $body);
	}

	private static function writeLoaderFile(string $scratchDir, string $body): void
	{
		$projectRoot = dirname(__DIR__, 4);
		FileSystem::write(
			$scratchDir . '/engine-loader.php',
			"<?php declare(strict_types = 1);\n\n"
			. "require_once '$projectRoot/tests/autoload.php';\n"
			. "require_once __DIR__ . '/ScratchEngineHelpers.php';\n\n"
			. "\$engine = new Latte\\Engine();\n"
			. $body
			. "\nreturn \$engine;\n",
		);
	}

	private static function writeHelpers(InvalidationScenario $scenario, string $fmtType): void
	{
		FileSystem::write($scenario->getScratchDir() . '/ScratchEngineHelpers.php', self::helpersSource($fmtType));
	}

	private static function writeMacros(InvalidationScenario $scenario, string $macro): void
	{
		FileSystem::write(
			$scenario->getScratchDir() . '/ScratchEngineMacros.php',
			"<?php declare(strict_types = 1);\n\n"
			. "final class ScratchEngineMacros extends Latte\\Macros\\MacroSet\n{\n\n"
			. "\tpublic static function install(Latte\\Compiler \$compiler): void\n\t{\n"
			. "\t\t\$me = new self(\$compiler);\n"
			. "\t\t\$me->addMacro('$macro', '/* $macro */');\n"
			. "\t}\n\n}\n",
		);
	}

	private static function helpersSource(string $fmtType): string
	{
		return "<?php declare(strict_types = 1);\n\n"
			. "final class ScratchEngineHelpers\n{\n\n"
			. "\tpublic static function fmt($fmtType \$v): string\n\t{\n\t\treturn '';\n\t}\n\n"
			. "\tpublic static function money(int \$v): string\n\t{\n\t\treturn '';\n\t}\n\n}\n";
	}

	/**
	 * @return list<string>
	 */
	private static function seedErrors(bool $orphan = true): array
	{
		return $orphan
			? [self::staticArgumentError(1, 'fmt'), self::orphan(), self::staticArgumentError(2, 'money')]
			: [self::staticArgumentError(1, 'fmt'), self::staticArgumentError(2, 'money')];
	}

	private static function staticArgumentError(int $line, string $method): string
	{
		return "eng/a.latte:$line :: argument.type :: Parameter #1 \$v of static method ScratchEngineHelpers::$method()"
			. ' expects int, string given.';
	}

	private static function orphan(): string
	{
		return 'eng/a.latte:1 :: orisai.nette.latte.orphanTemplate :: No analysable render, include or layout path reaches'
			. ' this template file.';
	}

}
