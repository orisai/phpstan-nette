<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function implode;

// A function a renderer calls and a script rendering on its own: an edit of the function's body, an assignment moved
// across the render inside it, an edit and a line shift in the script and the script deleted each re-analyse
// exactly the files whose facts changed, and a cold run agrees with the warm one.
final class ScriptUnitInvalidationTest extends LatteInvalidationMatrixCase
{

	private const COUNT_UNDEFINED = 'shared.latte:1 :: variable.undefined :: Undefined variable: $count';

	private const NAME_STRING = 'mail.latte:1 :: property.nonObject :: Cannot access property $x on string.';

	public function testAFunctionBodyAndAScriptEditedAndTheScriptDeleted(): void
	{
		$this->assertScenario(
			'script-units',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'functions.php',
						self::functions("\t\$template->count = 1;\n\t\$template->render(__DIR__ . '/shared.latte');\n"),
					),
					'expect' => [self::NAME_STRING, 'shared.latte:1 :: property.nonObject :: Cannot access property $x on int.'],
					'reanalysed' => ['ScratchControl.php', 'functions.php', 'shared.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'functions.php',
						self::functions("\t\$template->render(__DIR__ . '/shared.latte');\n\t\$template->count = 1;\n"),
					),
					'expect' => [
						self::NAME_STRING,
						self::COUNT_UNDEFINED . ' | ScratchControl::render() assigns it only after rendering the template.',
					],
					'reanalysed' => ['ScratchControl.php', 'functions.php', 'shared.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'scripts/mail.php',
						self::script("['name' => 1]"),
					),
					'expect' => [
						'mail.latte:1 :: property.nonObject :: Cannot access property $x on int.',
						self::COUNT_UNDEFINED . ' | ScratchControl::render() assigns it only after rendering the template.',
					],
					'reanalysed' => ['mail.latte', 'scripts/mail.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'scripts/mail.php',
						"<?php declare(strict_types = 1);\n\n// shifted\n" . self::scriptBody("['name' => 1]"),
					),
					'expect' => [
						'mail.latte:1 :: property.nonObject :: Cannot access property $x on int.',
						self::COUNT_UNDEFINED . ' | ScratchControl::render() assigns it only after rendering the template.',
					],
					'reanalysed' => ['scripts/mail.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete('scripts/mail.php'),
					'expect' => [
						'mail.latte:1 :: orisai.nette.latte.orphanTemplate :: No analysable render, include or layout path'
							. ' reaches this template file.',
						'mail.latte:1 :: variable.undefined :: Undefined variable: $name',
						self::COUNT_UNDEFINED . ' | ScratchControl::render() assigns it only after rendering the template.',
					],
					'reanalysed' => ['mail.latte'],
				],
			],
			static fn (InvalidationScenario $scenario) => self::seedUnits($scenario),
			[self::NAME_STRING, self::COUNT_UNDEFINED],
		);
	}

	public function testSingleProcessAndSpawnedWorkersAgree(): void
	{
		$single = $this->newScenario('script-units-single')->singleProcess();
		$workers = $this->newScenario('script-units-workers')->spawnWorkers();

		try {
			foreach ([$single, $workers] as $scenario) {
				$this->seed($scenario);
				self::seedUnits($scenario);
			}

			$singleRun = $single->run();
			self::assertSame(
				self::NAME_STRING . "\n" . self::COUNT_UNDEFINED,
				$singleRun->getErrorText(),
				$singleRun->getDiagnostics(),
			);
			$cold = $workers->run();
			self::assertSame($singleRun->getErrorText(), $cold->getErrorText(), $cold->getDiagnostics());
			$warm = $workers->run();
			self::assertSame(0, $warm->getReanalysedFiles(), implode(', ', $warm->getAnalysedFiles()));
			self::assertSame($singleRun->getErrorText(), $warm->getErrorText());
		} finally {
			$single->cleanup();
			$workers->cleanup();
		}
	}

	private static function seedUnits(InvalidationScenario $scenario): void
	{
		$scenario->write(self::CONTROL . '.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
class ScratchControl extends \Nette\Application\UI\Control
{

	public function render(): void
	{
		show($this->template);
	}

}

PHP);
		$scenario->write('functions.php', self::functions("\t\$template->render(__DIR__ . '/shared.latte');\n"));
		$scenario->write('shared.latte', "{\$count->x}\n");
		$scenario->write('scripts/mail.php', self::script("['name' => 'x']"));
		$scenario->write('mail.latte', "{\$name->x}\n");
	}

	private static function functions(string $body): string
	{
		return "<?php declare(strict_types = 1);\n\n"
			. "function show(\\Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template): void\n{\n"
			. $body
			. "}\n";
	}

	private static function script(string $params): string
	{
		return "<?php declare(strict_types = 1);\n\n" . self::scriptBody($params);
	}

	private static function scriptBody(string $params): string
	{
		return "\$latte = new Latte\\Engine();\n"
			. "echo \$latte->renderToString(__DIR__ . '/../mail.latte', $params);\n";
	}

}
