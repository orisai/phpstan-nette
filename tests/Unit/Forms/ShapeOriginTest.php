<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms;

use OriPhpstan\Nette\Forms\Shape\ShapeOrigin;
use OriPhpstan\Nette\Forms\Shape\VariantTip;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class ShapeOriginTest extends BaseTestCase
{

	public function testAJoinIsTheSameInAnyOrder(): void
	{
		$with = new ShapeOrigin(['B::create()'], ['first' => [['B::create()', ['$this->on']]]]);
		$without = new ShapeOrigin(['A::create()']);
		$joined = $with->joinedWith($without, ['first' => true], []);

		self::assertSame($joined->toArray(), $without->joinedWith($with, [], ['first' => true])->toArray());
		self::assertSame([['B::create()', ['$this->on']]], $joined->addsOf('first'));
		self::assertSame(['B::create()'], $joined->holdersOf('first'));
		self::assertSame(['A::create()'], $joined->lackersOf('first'));
		self::assertSame([], $joined->addsOf('other'));
		self::assertEquals($joined, ShapeOrigin::fromArray($joined->toArray()));
	}

	public function testTheTip(): void
	{
		$added = new ShapeOrigin(['A::create()'], ['first' => [['A::create()', []]]]);

		self::assertSame("A::create() adds it to 'box' on some paths only.", VariantTip::of($added, 'box', 'first'));
		self::assertSame(
			'A::create() adds it to the container on some paths only.',
			VariantTip::of($added, null, 'first'),
		);
		self::assertSame(
			"The 'box' of A::create() has it, the 'box' of B::create() does not.",
			VariantTip::of(
				$added->joinedWith(new ShapeOrigin(['B::create()']), ['first' => true], []),
				'box',
				'first',
			),
		);
		self::assertNull(VariantTip::of($added, 'box', 'other'));
	}

}
