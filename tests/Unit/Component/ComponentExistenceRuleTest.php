<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\ComponentExistenceRule;
use OriPhpstan\Nette\Component\Tracing\AttachmentTracer;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;

/**
 * @extends RuleTestCase<ComponentExistenceRule>
 */
final class ComponentExistenceRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const Fixtures = __DIR__ . '/../../Doubles/Component/Existence';

	private const RUNS_FACTORY = 'The check runs the factory itself, so it holds the component afterwards on every path.';

	protected function getRule(): Rule
	{
		$tracer = self::getContainer()->getService('orisai.nette.component.attachmentTracer');
		assert($tracer instanceof AttachmentTracer);
		$children = self::getContainer()->getService('orisai.nette.component.children');
		assert($children instanceof ComponentChildren);

		return new ComponentExistenceRule(
			TestGuard::of(self::getContainer()),
			$tracer,
			$children,
			self::getContainer()->getByType(ReflectionProvider::class),
			true,
		);
	}

	public function testReadsOfChildrenTheTreeDoesNotHold(): void
	{
		$presenter = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Existence\\ExistencePresenter';
		$later = 'The container may hold children the analysis does not name: a method running after the constructor may '
			. 'add a child';
		$control = 'Nette\\Application\\UI\\Control';
		$this->analyse(
			[self::Fixtures . '/ExistencePresenter.php', self::Fixtures . '/ExistenceControl.php'],
			[
				[
					"Component 'nope' may not exist on Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Existence\\ExistenceControl.",
					13,
					$later . "; a subclass may declare its factory. Check isset(\$container['nope']) before reading it.",
				],
				["Component 'nope' may not exist on $presenter.", 25, $later . self::check('nope')],
				["Component 'nope' may not exist on $presenter.", 26, $later . self::check('nope')],
				["Component 'conditional' may not exist on $presenter.", 28, $later . self::check('conditional')],
				["Component 'Grid' may not exist on $presenter.", 29, $later . self::check('Grid')],
				[
					"Component 'missing' does not exist on $control.",
					67,
					"No path holds it here, and $control declares no createComponentMissing().",
				],
				[
					"Component 'sometimes' may not exist on $control.",
					77,
					'It is added on some paths only' . self::check('sometimes'),
				],
				[
					"Component 'held' does not exist on $control.",
					86,
					"No path holds it here, and $control declares no createComponentHeld().",
				],
				[
					"Component 'inner' does not exist on $control.",
					91,
					"No path holds it here, and $control declares no createComponentInner().",
				],
				["Component 'grid' in isset() always exists on $presenter.", 102, self::RUNS_FACTORY],
				[
					"Component 'none' in isset() never exists on $control.",
					107,
					'No path holds it here, and no factory creates it.',
				],
				["Component 'grid' in offsetExists() always exists on $presenter.", 111, self::RUNS_FACTORY],
			],
		);
	}

	private static function check(string $name): string
	{
		return ". Check isset(\$container['$name']) before reading it.";
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [
			dirname(__DIR__, 2) . '/Fixtures/Component/phpstan-test.neon',
		];
	}

}
