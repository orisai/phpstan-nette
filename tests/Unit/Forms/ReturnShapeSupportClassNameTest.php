<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use OriPhpstan\Nette\Forms\Component\ReturnShapeSupport;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

/**
 * The read-back of the two class-name sentinels FormShapeAnalyzer writes: neither names a loadable class, a real single
 * class is no sentinel.
 */
final class ReturnShapeSupportClassNameTest extends BaseTestCase
{

	/**
	 * @return iterable<string, array{string|null, bool}>
	 */
	public static function classNameProvider(): iterable
	{
		// A provider, not literal arguments: PHPStan analyses these tests and folds the static predicate called with a
		// constant to a constant, reporting every assertion as always true or false.
		yield 'null' => [null, true];
		yield 'mixed sentinel' => ['mixed', true];
		yield 'leading-slash mixed sentinel' => ['\\mixed', true];
		yield 'pipe-joined pseudo-class' => ['Foo\\Bar|Foo\\Baz', true];
		yield 'leading-slash pipe-joined pseudo-class' => ['\\Foo\\Bar|\\Foo\\Baz', true];
		yield 'single concrete class' => ['Foo\\Bar', false];
		yield 'leading-slash single concrete class' => ['\\Foo\\Bar', false];
		yield 'class whose name merely contains mixed' => ['Foo\\MixedThing', false];
	}

	/** @dataProvider classNameProvider */
	public function testIsClassNameUnresolved(?string $className, bool $unresolved): void
	{
		self::assertSame($unresolved, ReturnShapeSupport::isClassNameUnresolved($className));
	}

}
