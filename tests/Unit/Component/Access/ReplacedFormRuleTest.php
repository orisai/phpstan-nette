<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Access;

use OriPhpstan\Nette\Forms\Rule\ReplacedFormRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;

/**
 * @extends RuleTestCase<ReplacedFormRule>
 */
final class ReplacedFormRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const NS = 'Tests\OriPhpstan\Nette\Doubles\Component\Access\App\\';

	protected function getRule(): Rule
	{
		return self::getContainer()->getByType(ReplacedFormRule::class);
	}

	public function testAFormOfOtherValues(): void
	{
		$app = dirname(__DIR__, 3) . '/Doubles/Component/Access/App/';
		$this->analyse([$app . 'ReplacingOrderControl.php', $app . 'OverridingOrderControl.php'], [
			self::change('nullable', 'of the value non-empty-string|null', 'string'),
			self::change('left', 'left out of the values', 'in them'),
			self::change('choice', "of the value 'a'|'c'|null", "'a'|'b'|null"),
		]);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [dirname(__DIR__, 3) . '/Fixtures/Component/phpstan-access.neon'];
	}

	/**
	 * @return array{string, int, string}
	 */
	private static function change(string $field, string $given, string $expected): array
	{
		return [
			"The component 'form-" . $field . "' of " . self::NS . 'ReplacingOrderControl is ' . $given
				. ', the one of its parent class ' . self::NS . 'ReplacedOrderControl is ' . $expected . '.',
			17,
			'Code of ' . self::NS . 'ReplacedOrderControl relies on it. Keep it, or allow it there by'
				. ' @orisai-nette-component-scope subclass change form-' . $field . '.',
		];
	}

}
