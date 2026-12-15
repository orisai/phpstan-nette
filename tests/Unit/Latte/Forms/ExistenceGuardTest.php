<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Forms;

use OriPhpstan\Nette\Latte\Forms\ExistenceGuard;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class ExistenceGuardTest extends BaseTestCase
{

	public function testAPathOfAnInvalidComponentNameCannotBeRead(): void
	{
		self::assertSame(['a', 'b'], ExistenceGuard::pathOf("\$form['a']['b']"));
		self::assertNull(ExistenceGuard::pathOf("\$form['a b']"));
	}

	/** A guard longer than the reference's path, or a reference of no name, is not named by the guard. */
	public function testAGuardCoversOnlyAReferenceItsPathEnds(): void
	{
		self::assertTrue(ExistenceGuard::covers([['b']], ['a'], 'b'));
		self::assertFalse(ExistenceGuard::covers([['x', 'a', 'b']], ['a'], 'b'));
		self::assertFalse(ExistenceGuard::covers([['a']], [], null));
		self::assertTrue(ExistenceGuard::covers([['a'], null], [], null));
	}

}
