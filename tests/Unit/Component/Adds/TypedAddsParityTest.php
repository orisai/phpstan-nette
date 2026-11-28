<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Adds;

use Nette\ComponentModel\IComponent;
use OriPhpstan\Nette\Component\Adds\ComponentAddIndex;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Adds\TypedAddsCollector;
use OriPhpstan\Nette\Component\Adds\TypedAddsSiteCollector;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\OriPhpstan\Nette\Doubles\Component\TypedAdds\TypedAddsControl;
use Tests\OriPhpstan\Nette\Doubles\Component\TypedAdds\TypedAddsPresenter;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function assert;
use function dirname;
use function glob;
use function str_replace;

/**
 * @extends RuleTestCase<TypedAddsParityRule>
 */
final class TypedAddsParityTest extends RuleTestCase
{

	use VersionGroupGate;

	private const Fixtures = __DIR__ . '/../../../Doubles/Component/TypedAdds';

	protected function getRule(): Rule
	{
		$adds = self::getContainer()->getService('orisai.nette.component.adds');
		assert($adds instanceof ComponentAdds);
		$index = self::getContainer()->getService('orisai.nette.component.addIndex');
		assert($index instanceof ComponentAddIndex);

		return new TypedAddsParityRule(
			$adds,
			$index,
			[[TypedAddsPresenter::class, 'outside'], [TypedAddsControl::class, 'outside']],
		);
	}

	protected function getCollectors(): array
	{
		return [
			self::getContainer()->getByType(TypedAddsCollector::class),
			self::getContainer()->getByType(TypedAddsSiteCollector::class),
		];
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
		return [dirname(__DIR__, 3) . '/Fixtures/Component/phpstan-typed-adds.neon'];
	}

	public function testTypedFactsAreASubsetOfTheSyntacticOnes(): void
	{
		$files = glob(self::Fixtures . '/*.php');
		self::assertNotFalse($files);
		$control = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\TypedAdds\\TypedAddsControl';
		$handler = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\TypedAdds\\TypedAddsHandler';
		$sheet = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorSheet::setValue()';
		$picker = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\VendorPicker::pickItems()';
		$presenter = TypedAddsPresenter::class;
		$component = IComponent::class;
		$unread = ', which the analysis does not read';
		$related = 'Tests\\OriPhpstan\\Nette\\Doubles\\Component\\Adds\\Packages\\Related\\RelatedStore::store()';
		$children = "syntactic: $handler::children() hands it to $sheet$unread";
		// Of nette's data getters only a first-party override declaring a container stays (NetteDataGetters).
		$dataGetters = "syntactic: $handler::dataGetters() hands it to $sheet$unread";
		// The second pair, a control: a child read may be it (ruling of 2026-11-25 for presenters only).
		$this->analyse($files, [
			["syntactic: $control::addThroughUntyped() adds it", -1],
			["syntactic: $control::attachChild() adds it", -1],
			["syntactic: $control::attachTo() adds it", -1],
			["syntactic: $control::attachWith() adds it", -1],
			["syntactic: $control::handChild() hands it to $sheet$unread", -1],
			["syntactic: $handler::children() adds it", -1],
			[$children, -1],
			[$children, -1],
			[$children, -1],
			[$dataGetters, -1],
			["removed: $handler::narrowedReceiver() hands it to $picker$unread at TypedAddsHandler.php "
				. '["hand","' . self::json($handler) . '","narrowedReceiver",[["type","' . self::json($presenter)
				. '","#0"]],[],["method","pickItems","type","' . self::json($component) . '","#1"],0,[],null,[]]', -1],
			["syntactic: $control::addThroughUntyped() adds it", -1],
			["syntactic: $control::attachChild() adds it", -1],
			["syntactic: $control::attachTo() adds it", -1],
			["syntactic: $control::attachWith() adds it", -1],
			[$dataGetters, -1],
			["syntactic: $handler::narrowedReceiver() hands it to $picker$unread", -1],
			["syntactic: $handler::packaged() hands it to $related$unread", -1],
			["syntactic: $handler::reflected() hands it to ReflectionProperty::setValue()$unread", -1],
			["syntactic: $handler::serviceChain() hands it to an object the analysis cannot type$unread", -1],
			["typed as: $handler::serviceChain() hands it to $sheet$unread at TypedAddsHandler.php "
				. '["hand","' . self::json(
					$handler,
				) . '","serviceChain",[["type","Tests\\\\OriPhpstan\\\\Nette\\\\Doubles\\\\Component\\\\TypedAdds\\\\TypedAddsPresenter","#0"]],[],'
				. '["method","setValue","call","getByType","property","container"],0,[],null,[]]', -1],
		]);
	}

}
