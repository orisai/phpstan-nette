<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Forms;

use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

final class ComponentNameSyntaxTest extends BaseTestCase
{

	public function testAValueInASegmentMakesTheWholeSegmentDynamic(): void
	{
		self::assertSame('rows-*', ComponentNameSyntax::interpolatedPattern([[true, 'rows-'], [false, '']]));
		self::assertSame(
			'rows-*-name',
			ComponentNameSyntax::interpolatedPattern([[true, 'rows-'], [false, ''], [true, '-name']]),
		);
		self::assertSame('*', ComponentNameSyntax::interpolatedPattern([[true, 'row'], [false, '']]));
		self::assertSame('a-*', ComponentNameSyntax::interpolatedPattern([[true, 'a-x'], [false, ''], [true, 'y']]));
	}

	public function testALiteralPartThatIsNoNameMakesThePatternNoName(): void
	{
		self::assertNull(ComponentNameSyntax::interpolatedPattern([[true, 'rows-'], [false, ''], [true, '--name']]));
		self::assertNull(ComponentNameSyntax::interpolatedPattern([[true, 'a b-'], [false, '']]));
		self::assertNull(ComponentNameSyntax::interpolatedPattern([[true, "a\0-"], [false, '']]));
	}

	public function testTheDynamicSegmentIsFoundInAPattern(): void
	{
		self::assertTrue(ComponentNameSyntax::hasDynamicSegment('rows-*-name'));
		self::assertTrue(ComponentNameSyntax::hasDynamicSegment('*'));
		self::assertFalse(ComponentNameSyntax::hasDynamicSegment('rows-0-name'));
		self::assertSame([[3, 'a-*'], [7, '*']], ComponentNameSyntax::sortedNames([[7, '*'], [3, 'a-*']]));
	}

}
