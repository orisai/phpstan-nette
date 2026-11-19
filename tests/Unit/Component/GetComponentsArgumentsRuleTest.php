<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use Nette\ComponentModel\Container;
use Nette\DeprecatedException;
use Nette\Forms\Controls\TextInput;
use OriPhpstan\Nette\Component\GetComponentsArgumentsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Component\Fixtures\GetComponentsArguments;
use function dirname;

/**
 * nette/component-model 4: getComponents() throws when its first (recursive) or second (filter) argument is truthy.
 *
 * @extends RuleTestCase<GetComponentsArgumentsRule>
 */
final class GetComponentsArgumentsRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	protected function getRule(): Rule
	{
		return new GetComponentsArgumentsRule(TestGuard::of(self::getContainer()), true);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 2) . '/Fixtures/Component/phpstan-test.neon'];
	}

	public function testTheRuntimeThrowsOnATruthyArgumentOnComponentModel4(): void
	{
		$container = new Container();
		$throws = [];
		foreach ([[], [false], [false, null], [true], [false, TextInput::class]] as $arguments) {
			try {
				GetComponentsArguments::run($container, $arguments);
				$throws[] = false;
			} catch (DeprecatedException $e) {
				$throws[] = true;
			}
		}

		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/component-model', '^4.0')
				? [false, false, false, true, true]
				: [false, false, false, false, false],
			$throws,
		);
	}

	public function testArgumentsThrowOnComponentModel4(): void
	{
		$container = 'Nette\ComponentModel\Container';
		$this->analyse(
			[__DIR__ . '/Fixtures/GetComponentsArguments.php'],
			InstalledVersionsGuard::satisfies('nette/component-model', '^4.0')
				? [
					["Call to $container::getComponents() with a recursive flag throws.", 25, 'Use getComponentTree() instead.'],
					["Call to $container::getComponents() with a filter type throws.", 26, 'Filter the components yourself.'],
					["Call to $container::getComponents() with a recursive flag may throw.", 27, 'Use getComponentTree() instead.'],
					["Call to $container::getComponents() with a filter type may throw.", 28, 'Filter the components yourself.'],
				]
				: [],
		);
	}

}
