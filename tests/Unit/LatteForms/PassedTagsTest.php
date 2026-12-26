<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms;

use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\LatteForms\FormTagCheckCollector;
use OriPhpstan\Nette\LatteForms\PassedTags;
use OriPhpstan\Nette\LatteForms\TagOrder;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

/**
 * @phpstan-import-type FormTag from FormTagCheckCollector
 */
final class PassedTagsTest extends BaseTestCase
{

	private const INPUT = ControlReference::KIND_INPUT;

	private const LABEL = ControlReference::KIND_LABEL;

	public function testTheTagsOfALineAreToldByTheirOrder(): void
	{
		$first = self::reference(self::INPUT, 2);
		$second = self::reference(self::INPUT, 2);
		$order = new TagOrder([[$first, $second]]);
		$passed = new PassedTags([self::tag(self::INPUT, 2, 0), self::tag(self::INPUT, 2, 1)]);

		self::assertSame(0, $passed->depthOf($order->keyOf($first)));
		self::assertSame(1, $passed->depthOf($order->keyOf($second)));
	}

	public function testATagIsPassedWhereEveryContextOfTheTemplatePassesIt(): void
	{
		$key = (new TagOrder([[$reference = self::reference(self::INPUT, 2)]]))->keyOf($reference);
		self::assertNotNull($key);

		self::assertTrue(
			(new PassedTags([self::tag(self::INPUT, 2, 1), self::tag(self::INPUT, 2, 1)]))->isPassed($key),
		);
		self::assertFalse(
			(new PassedTags([self::tag(self::INPUT, 2, 1), self::tag(self::INPUT, 2, 0)]))->isPassed($key),
		);
		self::assertFalse((new PassedTags([]))->isPassed($key));
	}

	public function testATagOfAKindThatIsNotKnownDecidesNothingOnItsLine(): void
	{
		$key = (new TagOrder([[$reference = self::reference(self::INPUT, 2)]]))->keyOf($reference);
		$tags = [self::tag(self::INPUT, 2, 1), self::tag(null, 2, 1)];

		self::assertSame(0, (new PassedTags($tags))->depthOf($key));
	}

	public function testATagOfAnotherCountIsNotPassed(): void
	{
		$references = [self::reference(self::INPUT, 2), self::reference(self::INPUT, 2)];
		$key = (new TagOrder([$references]))->keyOf($references[0]);

		self::assertSame(0, (new PassedTags([self::tag(self::INPUT, 2, 1)]))->depthOf($key));
	}

	public function testTheTagsOfTwoFormsOnOneLineHaveNoOrder(): void
	{
		$first = self::reference(self::INPUT, 2);
		$second = self::reference(self::INPUT, 2);
		$order = new TagOrder([[$first], [$second]]);

		self::assertNull($order->keyOf($first));
		self::assertNull($order->keyOf($second));
		self::assertSame(0, (new PassedTags([self::tag(self::INPUT, 2, 1)]))->depthOf(null));
	}

	/** The call of a label has the line of the tag after it on the older engine. */
	public function testLabelsAreToldByTheirOrderInTheTemplate(): void
	{
		$first = self::reference(self::LABEL, 2);
		$second = self::reference(self::LABEL, 5);
		$order = new TagOrder([[$second], [$first]]);
		$passed = new PassedTags([self::tag(self::LABEL, 6, 1), self::tag(self::LABEL, 3, 0)]);

		self::assertSame(0, $passed->depthOf($order->keyOf($first)));
		self::assertSame(1, $passed->depthOf($order->keyOf($second)));
		self::assertSame(
			0,
			(new PassedTags([self::tag(self::LABEL, 3, 1)]))->depthOf($order->keyOf($second)),
		);
	}

	/**
	 * @param ControlReference::KIND_* $kind
	 */
	private static function reference(string $kind, int $line): ControlReference
	{
		return new ControlReference($kind, 'first', [], $line, false);
	}

	/**
	 * @param ControlReference::KIND_*|null $kind
	 * @return FormTag
	 */
	private static function tag(?string $kind, int $line, int $passed): array
	{
		return ['a.latte', $line, $kind === self::LABEL, 'first', [], [], $kind, $passed];
	}

}
