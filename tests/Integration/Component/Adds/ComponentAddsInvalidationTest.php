<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Adds;

use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

// A read of a component no first-party code adds is certain; an add appearing in a file the reading file never read (a new
// file or an edit of one the index keeps), or a subclass declaring the factory, makes it possible on a warm run as on a
// cold one, and going away makes it certain again.
final class ComponentAddsInvalidationTest extends LatteInvalidationMatrixCase
{

	private const CERTAIN = 'ScratchAddPresenter.php:8 :: orisai.nette.component.noSuchComponent :: '
		. "Component 'outside' does not exist on ScratchAddPresenter.";

	private const POSSIBLY = 'ScratchAddPresenter.php:8 :: orisai.nette.component.possiblyNoSuchComponent :: '
		. "Component 'outside' may not exist on ScratchAddPresenter.";

	private const DEAD_WIRE = 'ScratchAddWiring.php:6 :: shipmonk.deadMethod :: Unused ScratchAddWiring::wire';

	public function testAnAddInAnUnrelatedFileOpensTheReadAndItsRemovalClosesIt(): void
	{
		$this->assertScenario(
			'component-adds-outside',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddWiring.php',
						self::wiringSource(),
					),
					'expect' => [self::POSSIBLY, self::DEAD_WIRE],
					'reanalysed' => ['ScratchAddPresenter.php', 'ScratchAddWiring.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete('ScratchAddWiring.php'),
					'expect' => [self::CERTAIN],
					'reanalysed' => ['ScratchAddPresenter.php'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchAddPresenter.php', self::presenterSource('final '));
				$scenario->write('ScratchAddChild.php', self::childSource());
			},
			[self::CERTAIN],
		);
	}

	public function testAnAddWrittenIntoAFileTheIndexKeepsOpensTheReadAndItsRemovalClosesIt(): void
	{
		$this->assertScenario(
			'component-adds-edited',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddWiring.php',
						self::wiringSource(),
					),
					'expect' => [self::POSSIBLY, self::DEAD_WIRE],
					'reanalysed' => ['ScratchAddPresenter.php', 'ScratchAddWiring.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddWiring.php',
						self::idleWiringSource(),
					),
					'expect' => [self::CERTAIN, self::DEAD_WIRE],
					'reanalysed' => ['ScratchAddPresenter.php', 'ScratchAddWiring.php'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchAddPresenter.php', self::presenterSource('final '));
				$scenario->write('ScratchAddChild.php', self::childSource());
				$scenario->write('ScratchAddWiring.php', self::idleWiringSource());
			},
			[self::CERTAIN, self::DEAD_WIRE],
		);
	}

	public function testASubclassDeclaringTheFactoryOpensTheReadOfAProject(): void
	{
		$this->setParameter('orisai.nette.packageType', 'project');
		$this->assertScenario(
			'component-adds-subclass',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchAddSubclass.php',
						self::subclassSource(),
					),
					'expect' => [self::POSSIBLY],
					'reanalysed' => ['ScratchAddPresenter.php', 'ScratchAddSubclass.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete(
						'ScratchAddSubclass.php',
					),
					'expect' => [self::CERTAIN],
					'reanalysed' => ['ScratchAddPresenter.php'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchAddPresenter.php', self::presenterSource(''));
				$scenario->write('ScratchAddChild.php', self::childSource());
			},
			[self::CERTAIN],
		);
	}

	private static function presenterSource(string $modifier): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

{$modifier}class ScratchAddPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		\$this['outside']->getName();
	}

}

PHP;
	}

	private static function childSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchAddChild extends Nette\Application\UI\Control
{

}

PHP;
	}

	private static function wiringSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchAddWiring
{

	public function wire(ScratchAddPresenter $presenter): void
	{
		$presenter->addComponent(new ScratchAddChild(), 'outside');
	}

}

PHP;
	}

	private static function idleWiringSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchAddWiring
{

	public function wire(ScratchAddPresenter $presenter): void
	{
		$presenter->getName();
	}

}

PHP;
	}

	private static function subclassSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchAddSubclass extends ScratchAddPresenter
{

	protected function createComponentOutside(): ScratchAddChild
	{
		return new ScratchAddChild();
	}

}

PHP;
	}

}
