<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Inject;

use PHPStan\Reflection\ConstructorsHelper;
use PHPStan\Rules\Properties\UninitializedPropertyRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;

/**
 * @extends RuleTestCase<UninitializedPropertyRule>
 */
final class InjectMembersWithPhpstanNetteRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	protected function getRule(): Rule
	{
		// @phpstan-ignore phpstanApi.constructor, phpstanApi.classConstant (PHPStan's own rule is what has to be exercised)
		return new UninitializedPropertyRule(self::getContainer()->getByType(ConstructorsHelper::class));
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [
			__DIR__ . '/uninitialized-with-phpstan-nette.neon',
			dirname(__DIR__, 4) . '/' . VendorDirectory::name() . '/phpstan/phpstan-nette/extension.neon',
		];
	}

	/**
	 * With phpstan/phpstan-nette declaring the inject properties too, the result is the same: no duplicate, no
	 * contradiction.
	 */
	public function testInjectMembers(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/InjectedService.php'], InjectMembersRuleTest::others());
	}

}
