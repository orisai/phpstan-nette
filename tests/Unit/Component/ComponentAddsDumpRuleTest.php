<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use OriPhpstan\Nette\Component\ComponentAddsDumpRule;
use OriPhpstan\Nette\Component\ComponentAddsJudgementRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\JudgedRule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function dirname;
use function str_replace;

/**
 * Every reason what may add a child to an object of a class, without a tip's limit: a value no component can be is
 * none, a `new` of a component class is one.
 *
 * @extends RuleTestCase<JudgedRule>
 */
final class ComponentAddsDumpRuleTest extends RuleTestCase
{

	use VersionGroupGate;

	private const Fixtures = __DIR__ . '/../../Doubles/Component/Existence';

	protected function getRule(): Rule
	{
		return new JudgedRule(
			new ComponentAddsDumpRule(
				TestGuard::of(self::getContainer()),
				self::getContainer()->getService('orisai.nette.component.childExistence'),
				self::createReflectionProvider(),
				true,
			),
			self::getContainer()->getByType(ComponentAddsJudgementRule::class),
		);
	}

	public function testEveryReasonIsDumped(): void
	{
		$presenter = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Existence\\OutsideAddedPresenter';
		$adder = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Existence\\OutsideAdder';
		$this->analyse(
			[self::Fixtures . '/AddsDump.php'],
			[
				[
					"What may add 'outside' to $presenter: \n$adder::wire() adds it: "
					. '["add","' . self::json($adder) . '","wire",[["type","' . self::json(
						$presenter,
					) . '","#0"]],["lit","outside"],[],-1,[],null,["Nette\\\\Application\\\\UI\\\\Control"]]',
					12,
				],
				["What may add 'closure' to $presenter: nothing", 13],
				["What may add 'object' to $presenter: nothing", 14],
				[
					"What may add 'control' to $presenter: \n$adder::write() adds it: "
					. '["add","' . self::json($adder) . '","write",[["type","' . self::json(
						$presenter,
					) . '","#0"]],["lit","control"],[],-1,[],null,["Nette\\\\Application\\\\UI\\\\Control"]]',
					15,
				],
				[
					"What may add 'either' to $presenter: \n$adder::write() adds it: "
					. '["add","' . self::json($adder) . '","write",[["type","' . self::json(
						$presenter,
					) . '","#0"]],["lit","either"],[],-1,[],null,["stdClass","Nette\\\\Application\\\\UI\\\\Control"]]',
					16,
				],
				["What may add 'data' to $presenter: nothing", 17],
				['dumpComponentAdds() expects a class name and a child name as constant strings.', 18],
				["What may add 'outside' to $adder: nothing, it is no container", 19],
			],
		);
	}

	private static function json(string $class): string
	{
		return str_replace('\\', '\\\\', $class);
	}

	/**
	 * @return list<string>
	 */
	public static function getAdditionalConfigFiles(): array
	{
		return [
			dirname(__DIR__, 2) . '/Fixtures/Component/phpstan-existence.neon',
		];
	}

}
