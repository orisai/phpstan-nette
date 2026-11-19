<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Dic\Inject;

use PHPStan\Reflection\ConstructorsHelper;
use PHPStan\Rules\Properties\UninitializedPropertyRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

/**
 * @extends RuleTestCase<UninitializedPropertyRule>
 */
final class InjectMembersRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	/**
	 * @return list<array{string, int}>
	 */
	public static function others(): array
	{
		return [[self::message('never'), 19], [self::message('notInjected'), 21], [self::message('fromProtected'), 23]];
	}

	public static function message(string $property): string
	{
		return 'Class Tests\\OriPhpstan\\Nette\\Unit\\Dic\\Inject\\Fixtures\\InjectedService has an uninitialized property $'
			. $property . '. Give it default value or assign it in the constructor.';
	}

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
		return [__DIR__ . '/uninitialized.neon'];
	}

	// A public inject method assigns as a constructor does, an @inject or #[Inject] property is filled; a protected
	// inject method nette/di does not call, and any other property, stay uninitialised.
	public function testInjectMethodsAndPropertiesInitialise(): void
	{
		$this->analyse([__DIR__ . '/Fixtures/InjectedService.php'], self::others());
	}

}
