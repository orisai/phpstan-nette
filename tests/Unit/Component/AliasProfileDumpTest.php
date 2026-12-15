<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component;

use Nette\Utils\Finder;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\TypedAddsCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddsSiteCollector;
use OriPhpstan\Nette\Component\ComponentAddsDumpRule;
use OriPhpstan\Nette\Component\ComponentAddsJudgementRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Toolkit\JudgedRule;
use Tests\OriPhpstan\Nette\Toolkit\TestGuard;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function sort;
use function str_replace;

/**
 * A dump of a class_alias() of the scanned code answers as its original, from what the workers resolved: an alias of a
 * container, of a class that is none and of a class that is not known.
 *
 * @extends RuleTestCase<JudgedRule>
 */
final class AliasProfileDumpTest extends RuleTestCase
{

	use VersionGroupGate;

	private const NS = 'Tests\\OriPhpstan\\Nette\\Unit\\Component\\Fixtures\\AliasProfile\\';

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

	protected function getCollectors(): array
	{
		return [
			self::getContainer()->getByType(TypedAddsCollector::class),
			self::getContainer()->getByType(TypedAddsSiteCollector::class),
		];
	}

	public function testAnAliasIsDumpedAsItsOriginalWithoutReflection(): void
	{
		$adds = self::getContainer()->getService('orisai.nette.component.adds');
		assert($adds instanceof ComponentAdds);
		$control = self::NS . 'AliasedControl';
		$adder = self::NS . 'AliasedAdder';
		$type = '[["type","' . self::json($control) . '","#0"]]';
		$added = "\n$adder::wire() adds it: " . '["add","' . self::json($adder) . '","wire",' . $type
			. ',["lit","outside"],[],-1,[],null,["Nette\\\\Application\\\\UI\\\\Control"]]';
		$before = clone $adds->statistics();
		$this->analyse(self::files('PlainAliasDump.php'), [
			["What may add 'outside' to $control: $added", 12],
			["What may add 'outside' to " . self::NS . "ControlAlias: $added", 13],
			["What may add 'outside' to " . self::NS . "MissingAlias: \nthe class is not known", 14],
		]);
		$after = $adds->statistics();
		self::assertSame(
			['fellBack' => 0, 'reflected' => 0],
			['fellBack' => $after->fellBack - $before->fellBack, 'reflected' => $after->reflected - $before->reflected],
		);
	}

	public function testAnAliasOfAClassThatIsNoContainerHasNoProfile(): void
	{
		$this->analyse(self::files('AliasDump.php'), [
			["What may add 'outside' to " . self::NS . 'PlainAlias: nothing', 12],
		]);
	}

	/**
	 * @return list<string>
	 */
	private static function files(string $except): array
	{
		$files = [];
		foreach (Finder::findFiles('*.php')->exclude($except)->in(__DIR__ . '/Fixtures/AliasProfile') as $file) {
			$files[] = (string) $file;
		}

		sort($files);

		return $files;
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
		return [__DIR__ . '/Fixtures/AliasProfile/phpstan.neon'];
	}

}
