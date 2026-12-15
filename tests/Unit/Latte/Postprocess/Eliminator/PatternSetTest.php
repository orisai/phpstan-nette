<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Postprocess\Eliminator;

use LogicException;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\PatternSet;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class PatternSetTest extends BaseTestCase
{

	public function testARoleIsNamedOnlyByExactlyOneName(): void
	{
		$set = new PatternSet([], ['one' => ['a'], 'two' => ['a', 'b']]);

		self::assertSame('a', $set->name('one'));

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Role "two" has 2 names, exactly one expected.');
		$set->name('two');
	}

	public function testAnAbsentRoleHasNoName(): void
	{
		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('Role "absent" has 0 names, exactly one expected.');
		(new PatternSet())->name('absent');
	}

}
