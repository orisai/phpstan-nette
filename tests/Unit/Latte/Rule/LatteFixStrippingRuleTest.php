<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Rule\LatteProvenanceTipRule;
use PhpParser\Node\Expr\ConstFetch;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Rule\Fixtures\AlwaysFixesTrueConstantRule;

/**
 * @extends RuleTestCase<LatteProvenanceTipRule<ConstFetch>>
 */
final class LatteFixStrippingRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const FixtureDir = __DIR__ . '/../Fixtures/Rule';

	/**
	 * @return LatteProvenanceTipRule<ConstFetch>
	 */
	protected function getRule(): Rule
	{
		return new LatteProvenanceTipRule(
			new AlwaysFixesTrueConstantRule(),
			new TemplateEdgeIndex(new LatteUniverse([], ''), TestAdapter::accessor()),
		);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/phpstan-test.neon'];
	}

	public function testFixIsAppliedForAPhpFile(): void
	{
		$this->fix(
			self::FixtureDir . '/true-constant.input.php',
			self::FixtureDir . '/true-constant.fixed.php',
		);
	}

	/** The error keeps its message, identifier, tip and line without the fix. */
	public function testFixIsStrippedButErrorIsKeptForALatteFile(): void
	{
		$this->fix(
			self::FixtureDir . '/true-constant.latte',
			self::FixtureDir . '/true-constant.latte',
		);

		$this->analyse(
			[self::FixtureDir . '/true-constant.latte'],
			[
				['true constant is forbidden by this test fixture.', 5, 'Write false.'],
			],
		);
	}

}
