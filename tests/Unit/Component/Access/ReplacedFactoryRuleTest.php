<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Access;

use OriPhpstan\Nette\Component\Access\ReplacedFactoryRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;

/**
 * @extends RuleTestCase<ReplacedFactoryRule>
 */
final class ReplacedFactoryRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const NS = 'Tests\OriPhpstan\Nette\Doubles\Component\Access\App\\';

	private const APP = __DIR__ . '/../../../Doubles/Component/Access/App/';

	protected function getRule(): Rule
	{
		return self::getContainer()->getByType(ReplacedFactoryRule::class);
	}

	public function testAComponentOfAnotherClass(): void
	{
		$this->analyse([self::APP . 'ReplacingControl.php'], [
			[
				"The component 'inner' of " . self::NS . 'ReplacingControl is ' . self::NS
					. 'OrderControl, the one of its parent class ' . self::NS
					. 'ContainerControl is Nette\Application\UI\Form.',
				11,
				self::tip('ContainerControl', 'change inner'),
			],
		]);
	}

	public function testAFactoryChangingWhatTheParentClassGaveIsJudgedWhereItChangesIt(): void
	{
		$this->analyse([self::APP . 'OverridingOrderControl.php'], []);
	}

	public function testAFormOfOtherContents(): void
	{
		$this->analyse([self::APP . 'ReplacingOrderControl.php'], [
			[self::lacks('form', "form-removed', 'form-inner-gone"), 17, self::replaced('remove form-removed')],
			[
				"The component 'form-other' of " . self::NS . 'ReplacingOrderControl is Nette\Forms\Controls\Checkbox,'
					. ' the one of its parent class ' . self::NS
					. 'ReplacedOrderControl is Nette\Forms\Controls\TextInput.',
				17,
				self::replaced('change form-other'),
			],
			[self::lacks('allowed', 'allowed-named'), 32, self::replaced('remove allowed-named')],
			[self::lacks('parts', 'parts-note'), 52, self::replaced('remove parts-note')],
		]);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/Fixtures/Component/phpstan-access.neon'];
	}

	private static function lacks(string $component, string $paths): string
	{
		return "The component '" . $component . "' of " . self::NS . "ReplacingOrderControl lacks '" . $paths
			. "', which the one of its parent class " . self::NS . 'ReplacedOrderControl has.';
	}

	private static function replaced(string $allowed): string
	{
		return self::tip('ReplacedOrderControl', $allowed);
	}

	private static function tip(string $class, string $allowed): string
	{
		return 'Code of ' . self::NS . $class
			. ' relies on it. Keep it, or allow it there by @orisai-nette-component-scope subclass ' . $allowed . '.';
	}

}
