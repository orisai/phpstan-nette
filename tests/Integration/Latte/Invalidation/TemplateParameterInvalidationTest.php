<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Nette\Application\UI\Control;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function array_merge;
use function sort;
use function str_replace;
use function strpos;

// In a closed project a template a method receives in a parameter is what its callers pass (MethodCallIndex): a caller
// added, edited to assign the variable and deleted each settles a warm run on what a cold one reports, re-analysing the
// caller, the method's class where the calls of its name change, and the template; a line shift in a caller re-analyses
// the caller only, as a call is known by its place among the calls of the name in its method.
final class TemplateParameterInvalidationTest extends LatteInvalidationMatrixCase
{

	private const UNDEFINED = 'shower.latte:1 :: variable.undefined :: Undefined variable: $z';

	// The corpus's own finding in a closed project, which no subclass may override.
	private const CORPUS = 'ScratchControl.php:6 :: return.unusedType :: Method ScratchControl::formatTemplateClass() never returns null so it can be removed from the return type.';

	public function testACallerAddedEditedAndDeleted(): void
	{
		$this->setParameter('projectType', 'closed');
		$this->assertScenario(
			'template-parameter-callers',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchFirstCaller.php',
						str_replace(
							"{\n\n\tpublic",
							"{\n\n\n\n\tpublic",
							self::caller('ScratchFirstCaller', "\$this->template->a = 1;\n\t\t"),
						),
					),
					'expect' => self::expect(['ScratchFirstCaller.php:11'], [self::UNDEFINED]),
					'reanalysed' => ['ScratchFirstCaller.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchSecondCaller.php',
						self::caller('ScratchSecondCaller', ''),
					),
					'expect' => self::expect(
						['ScratchFirstCaller.php:11', 'ScratchSecondCaller.php:8'],
						[
							'shower.latte:1 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $a might not be defined. | It is assigned when ScratchFirstCaller::render() renders this template, but not when ScratchSecondCaller::render() does.',
							self::UNDEFINED,
						],
					),
					'reanalysed' => ['ScratchSecondCaller.php', 'ScratchShower.php', 'shower.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchSecondCaller.php',
						self::caller('ScratchSecondCaller', "\$this->template->a = 2;\n\t\t"),
					),
					'expect' => self::expect(
						['ScratchFirstCaller.php:11', 'ScratchSecondCaller.php:9'],
						[self::UNDEFINED],
					),
					'reanalysed' => ['ScratchSecondCaller.php', 'shower.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete(
						'ScratchSecondCaller.php',
					),
					'expect' => self::expect(['ScratchFirstCaller.php:11'], [self::UNDEFINED]),
					'reanalysed' => ['ScratchShower.php', 'shower.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchShower.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchShower
{

	public function show(Nette\Application\UI\Template $t): void
	{
		$t->setFile(__DIR__ . '/shower.latte');
		$t->render();
	}

}

PHP);
				$scenario->write(
					'ScratchFirstCaller.php',
					self::caller('ScratchFirstCaller', "\$this->template->a = 1;\n\t\t"),
				);
				$scenario->write('shower.latte', "{\$a}{\$z}\n");
			},
			self::expect(['ScratchFirstCaller.php:9'], [self::UNDEFINED]),
		);
	}

	// nette/application 3.1 declares the template property `Template|DefaultTemplate|stdClass`, which a caller passing it
	// to a `Template` parameter is told.

	/**
	 * @param list<string> $callers
	 * @param list<string> $findings
	 * @return list<string>
	 */
	private static function expect(array $callers, array $findings): array
	{
		$expected = array_merge([self::CORPUS], $findings);
		$doc = (string) (new ReflectionClass(Control::class))->getDocComment();
		if (strpos($doc, '\\stdClass $template') !== false) {
			foreach ($callers as $caller) {
				$expected[] = $caller . ' :: argument.type :: Parameter #1 $t of method ScratchShower::show() expects Nette\\Application\\UI\\Template, Nette\\Application\\UI\\Template|stdClass given.';
			}
		}

		sort($expected);

		return $expected;
	}

	private static function caller(string $class, string $assign): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class $class extends Nette\Application\UI\Control
{

	public function render(): void
	{
		{$assign}(new ScratchShower())->show(\$this->template);
	}

}

PHP;
	}

}
