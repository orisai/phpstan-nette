<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Inject;

use PHPStan\Reflection\ConstructorsHelper;
use PHPStan\Rules\Properties\UninitializedPropertyRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_merge;

/**
 * @extends RuleTestCase<UninitializedPropertyRule>
 */
final class InjectMembersWithoutExtensionRuleTest extends RuleTestCase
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
		return [__DIR__ . '/bare.neon'];
	}

	/** Without the library, every property the inject members set is reported. */
	public function testInjectMembers(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/InjectedService.php'], array_merge(
			[
				[InjectMembersRuleTest::message('fromMethod'), 11], [InjectMembersRuleTest::message(
					'annotated',
				), 14], [InjectMembersRuleTest::message(
					'attributed',
				), 17]],
			InjectMembersRuleTest::others(),
		));
	}

}
