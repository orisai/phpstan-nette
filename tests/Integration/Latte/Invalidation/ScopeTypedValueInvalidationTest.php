<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\Fixtures\SettingFileReturnTypeExtension;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function str_replace;

/**
 * Edits of files the assigning body depends on, through PHPStan or an extension's DependencyTracker, re-type the value
 * and re-analyse the template.
 */
final class ScopeTypedValueInvalidationTest extends LatteInvalidationMatrixCase
{

	private const BOX = 'ScratchValueBox';

	private const UNUSED = 'ScratchUnrelated.php:6 :: shipmonk.deadMethod :: Unused ScratchUnrelated::get';

	private string $scratchDir = '';

	public function testAnEditOfAFileOnlyThePassDependsOnRetypesTheValue(): void
	{
		$this->assertScenario(
			'scope-value-dependency',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchGuard.php',
						self::guardSource('int'),
					),
					'expect' => [self::UNUSED, 'box.latte:1 :: property.nonObject :: Cannot access property $x on int.'],
					'reanalysed' => ['ScratchGuard.php', self::BOX . '.php', 'box.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchUnrelated.php',
						self::unrelatedSource('int'),
					),
					'expect' => [self::UNUSED, 'box.latte:1 :: property.nonObject :: Cannot access property $x on int.'],
					'reanalysed' => ['ScratchUnrelated.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchGuard.php',
						str_replace(
							"\t{\n\t}",
							"\t{\n\t\t// a body\n\t\tclearstatcache();\n\t}",
							self::guardSource('int'),
						),
					),
					'expect' => [self::UNUSED, 'box.latte:1 :: property.nonObject :: Cannot access property $x on int.'],
					'reanalysed' => ['ScratchGuard.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchGuard.php',
						self::guardSource('string'),
					),
					'expect' => [
						self::UNUSED,
						'box.latte:1 :: property.nonObject :: Cannot access property $x on string.',
					],
					'reanalysed' => ['ScratchGuard.php', self::BOX . '.php', 'box.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchGuard.php', self::guardSource('string'));
				$scenario->write('ScratchUnrelated.php', self::unrelatedSource('string'));
				$scenario->write(self::BOX . '.php', self::boxSource('$value = $_GET[\'v\'] ?? null;'
					. "\n\t\tScratchGuard::check(\$value);"));
				$scenario->write('box.latte', "{\$value->x}\n");
			},
			[self::UNUSED, 'box.latte:1 :: property.nonObject :: Cannot access property $x on string.'],
		);
	}

	public function testAnEditOfAFileAnExtensionDeclaresRetypesTheValue(): void
	{
		$this->assertScenario(
			'scope-value-extension',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write('setting.txt', "int\n"),
					'expect' => ['box.latte:1 :: property.nonObject :: Cannot access property $x on int.'],
					'reanalysed' => [self::BOX . '.php', 'box.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('setting.txt', "string\n");
				$scenario->write('ScratchSetting.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchSetting
{

	/**
	 * @return mixed
	 */
	public static function get()
	{
		return null;
	}

}

PHP);
				$scenario->write(self::BOX . '.php', self::boxSource('$value = ScratchSetting::get();'));
				$scenario->write('box.latte', "{\$value->x}\n");
			},
			['box.latte:1 :: property.nonObject :: Cannot access property $x on string.'],
		);
	}

	protected function scratchParameters(string $scratchDir): array
	{
		$this->scratchDir = $scratchDir;

		return [];
	}

	protected function scratchServices(): array
	{
		return [
			'scratchSettingExtension' => [
				'class' => SettingFileReturnTypeExtension::class,
				'arguments' => [$this->scratchDir . '/src/setting.txt'],
				'tags' => ['phpstan.broker.dynamicStaticMethodReturnTypeExtension'],
			],
		];
	}

	private static function guardSource(string $type): string
	{
		return "<?php declare(strict_types = 1);\n\nfinal class ScratchGuard\n{\n\n\t/**\n\t * @param mixed \$value\n"
			. "\t * @phpstan-assert $type \$value\n\t */\n\tpublic static function check(\$value): void\n\t{\n\t}\n\n}\n";
	}

	private static function unrelatedSource(string $type): string
	{
		return "<?php declare(strict_types = 1);\n\nfinal class ScratchUnrelated\n{\n\n\tpublic function get(): $type\n"
			. "\t{\n\t\tthrow new \\LogicException();\n\t}\n\n}\n";
	}

	private static function boxSource(string $value): string
	{
		$box = self::BOX;

		return <<<PHP
<?php declare(strict_types = 1);

/**
 * @property-read \\Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template
 */
final class $box extends \\Nette\\Application\\UI\\Control
{

	public function render(): void
	{
		$value
		\$this->template->value = \$value;
		\$this->template->render(__DIR__ . '/box.latte');
	}

}

PHP;
	}

}
