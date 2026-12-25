<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * An edit of the PHP code giving a template its values, and of the classes compared, settles the findings at the
 * declarations of the template in a warm run as in a cold one.
 */
final class ContradictedDeclarationInvalidationTest extends LatteInvalidationMatrixCase
{

	private const BOX = 'ScratchBoxControl';

	public function testAnEditedAssignmentChangesTheFindingOfTheTemplate(): void
	{
		$mismatch = static fn (string $type): string => 'box.latte:1 :: orisai.nette.latte.renderTypeMismatch'
			. ' :: Variable $value (ScratchAnimal) does not accept ' . $type . '.';

		$this->assertScenario(
			'contradicted-assignment',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::BOX . '.php',
						self::boxSource("'text'"),
					),
					'expect' => [$mismatch('string')],
					'reanalysed' => [self::BOX . '.php', 'box.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::BOX . '.php',
						self::boxSource("'text'", "<?php\n\n\n"),
					),
					'expect' => [$mismatch('string')],
					'reanalysed' => [self::BOX . '.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::BOX . '.php',
						self::boxSource('new ScratchStone()'),
					),
					'expect' => [$mismatch('ScratchStone')],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchStone.php',
						"<?php declare(strict_types = 1);\n\nfinal class ScratchStone extends ScratchAnimal\n{\n\n}\n",
					),
					'expect' => [],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write(
					'ScratchAnimal.php',
					"<?php declare(strict_types = 1);\n\nclass ScratchAnimal\n{\n\n}\n",
				);
				$scenario->write(
					'ScratchStone.php',
					"<?php declare(strict_types = 1);\n\nfinal class ScratchStone\n{\n\n}\n",
				);
				$scenario->write(self::BOX . '.php', self::boxSource('new ScratchAnimal()'));
				$scenario->write('box.latte', "{varType ScratchAnimal \$value}\n<p>x</p>\n");
			},
			[],
		);
	}

	private static function boxSource(string $value, string $open = '<?php'): string
	{
		return $open . <<<PHP
 declare(strict_types = 1);

/**
 * @property-read Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template
 */
final class ScratchBoxControl extends Nette\\Application\\UI\\Control
{

	public function render(): void
	{
		\$this->template->value = {$value};
		\$this->template->render(__DIR__ . '/box.latte');
	}

}

PHP;
	}

}
