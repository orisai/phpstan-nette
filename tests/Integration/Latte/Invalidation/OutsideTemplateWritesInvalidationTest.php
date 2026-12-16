<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

/**
 * A write on a control's template outside its render paths added, renamed and removed, the template and the control
 * untouched, settles a warm run on a cold one's findings.
 */
final class OutsideTemplateWritesInvalidationTest extends LatteInvalidationMatrixCase
{

	private const CHILD = 'ScratchChildControl';

	private const HOST = 'ScratchHostPresenter';

	public function testAWriteAddedRenamedAndRemoved(): void
	{
		$undefined = 'child.latte:1 :: variable.undefined :: Undefined variable: $fromFactory';
		$possibly = static fn (InvalidationScenario $scenario): array => [
			'child.latte:1 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $fromFactory might not be defined.'
				. ' | It is assigned on a template of ' . self::CHILD . ' in '
				. $scenario->projectRelative(
					self::HOST . '.php',
				) . ':10, outside the render paths the analysis follows.',
		];
		$this->assertScenario(
			'outside-template-writes',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::HOST . '.php',
						self::hostSource('$child->template->fromFactory = 1;'),
					),
					'expect' => $possibly,
					'reanalysed' => [self::HOST . '.php', 'child.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::HOST . '.php',
						self::hostSource('$child->template->fromElsewhere = 1;'),
					),
					'expect' => [$undefined],
					'reanalysed' => [self::HOST . '.php', 'child.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::HOST . '.php',
						self::hostSource('$child->template->fromFactory = 1;'),
					),
					'expect' => $possibly,
					'reanalysed' => [self::HOST . '.php', 'child.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::HOST . '.php',
						self::hostSource(''),
					),
					'expect' => [$undefined],
					'reanalysed' => [self::HOST . '.php', 'child.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$child = self::CHILD;
				$scenario->write(self::CHILD . '.php', <<<PHP
<?php declare(strict_types = 1);

final class $child extends \\Nette\\Application\\UI\\Control
{

	public function render(): void
	{
		\$template = \$this->getTemplate();
		\$template->setFile(__DIR__ . '/child.latte');
		\$template->render();
	}

}

PHP);
				$scenario->write(self::HOST . '.php', self::hostSource(''));
				$scenario->write('child.latte', "{\$fromFactory + 1}\n");
			},
			[$undefined],
		);
	}

	private static function hostSource(string $write): string
	{
		$host = self::HOST;
		$child = self::CHILD;

		return <<<PHP
<?php declare(strict_types = 1);

final class $host extends \\Nette\\Application\\UI\\Presenter
{

	protected function createComponentChild(): $child
	{
		\$child = new $child();
		\$this->addComponent(\$child, 'child');
		$write

		return \$child;
	}

}

PHP;
	}

}
