<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\DirectFactoryCallRule;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Doubles\Component\DirectFactory\DirectFactoryBailOuts;
use Tests\OriPhpstan\Nette\Doubles\Component\DirectFactory\DirectFactoryControl;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function sprintf;
use const PHP_VERSION_ID;

/**
 * @extends RuleTestCase<DirectFactoryCallRule>
 */
final class DirectFactoryCallRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const Fixtures = __DIR__ . '/../../Doubles/Component/DirectFactory';

	protected function getRule(): Rule
	{
		return new DirectFactoryCallRule(
			TestGuard::of(self::getContainer()),
			self::getContainer()->getByType(ReflectionProvider::class),
			true,
		);
	}

	public function testDirectCallsOfAFactory(): void
	{
		$datagrid = self::error('createComponentDatagrid', 'datagrid');
		$this->analyse(
			[self::Fixtures . '/DirectFactoryControl.php'],
			[
				[$datagrid, 19, self::tip('datagrid')],
				[$datagrid, 27, self::tip('datagrid')],
				[$datagrid, 28, self::tip('datagrid')],
				[$datagrid, 29, self::tip('datagrid')],
				[$datagrid, 30, self::tip('datagrid')],
				[$datagrid, 31, self::tip('datagrid')],
				[$datagrid, 32, self::tip('datagrid')],
				[self::callableError('createComponentDatagrid', 'datagrid'), 33, self::tip('datagrid')],
				[$datagrid, 34, self::tip('datagrid')],
				[self::error('createComponentPanel', 'panel'), 72, self::tip('panel')],
			],
		);
	}

	public function testAnOverrideCallsItsParentFactory(): void
	{
		$this->analyse(
			[self::Fixtures . '/DirectFactoryChild.php'],
			[[self::error('createComponentDatagrid', 'datagrid'), 21, self::tip('datagrid')]],
		);
	}

	/**
	 * A call whose class or receiver is unknown is not reported; a spread hides which argument addComponent() adds.
	 */
	public function testBailOuts(): void
	{
		$this->analyse(
			[self::Fixtures . '/DirectFactoryBailOuts.php'],
			[[
				self::error('createComponentDatagrid', 'datagrid', DirectFactoryBailOuts::class),
				26,
				self::tip('datagrid'),
			]],
		);
	}

	public function testAClassThatIsNoContainerHasNoFactories(): void
	{
		$this->analyse([self::Fixtures . '/NotAContainer.php'], []);
	}

	public function testCallablesAndPhp8Syntax(): void
	{
		if (PHP_VERSION_ID < 80_100) {
			self::markTestSkipped('First-class callables need PHP 8.1.');
		}

		$datagrid = self::error('createComponentDatagrid', 'datagrid');
		$this->analyse(
			[self::Fixtures . '/DirectFactoryCallables.php'],
			[
				[$datagrid, 10, self::tip('datagrid')],
				[self::callableError('createComponentDatagrid', 'datagrid'), 12, self::tip('datagrid')],
				[$datagrid, 14, self::tip('datagrid')],
			],
		);
	}

	private static function error(string $method, string $name, string $class = DirectFactoryControl::class): string
	{
		return sprintf(
			"Call to %s() creates a component %s does not hold; reading component '%s' creates another one.",
			$method,
			$class,
			$name,
		);
	}

	private static function callableError(string $method, string $name): string
	{
		return sprintf(
			"Calling the callable of %s() creates a component %s does not hold; reading component '%s' creates another one.",
			$method,
			DirectFactoryControl::class,
			$name,
		);
	}

	private static function tip(string $name): string
	{
		return sprintf("Read the component instead: \$this['%s'] or getComponent('%s').", $name, $name);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/../../Fixtures/Component/phpstan-test.neon'];
	}

}
