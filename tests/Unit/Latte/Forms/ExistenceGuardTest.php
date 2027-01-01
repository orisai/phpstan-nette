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

	public function testAConditionChecksOneComponent(): void
	{
		$checked = [
			"isset(\$form['a']['b'])" => "\$form['a']['b']",
			"\$form['a'] instanceof Nette\\Forms\\Control" => "\$form['a']",
			"\$form['a']['b'] instanceof \\Nette\\Forms\\Control" => "\$form['a']['b']",
			"\$form->getComponent('a', false) instanceof Control" => "\$form['a']",
			"\$form['a']->getComponent(\"b\") instanceof Control" => "\$form['a'][\"b\"]",
			"!\$form['a'] instanceof Control" => null,
			"!(\$form['a'] instanceof Control)" => null,
			"\$form['a'] instanceof Control || \$other" => null,
			'$form->getComponent($name, false) instanceof Control' => null,
			"\$form['a'] instanceof \$class" => null,
			'$form instanceof Form' => null,
		];
		foreach ($checked as $condition => $expected) {
			self::assertSame($expected, ExistenceGuard::checkedBy($condition), $condition);
		}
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
