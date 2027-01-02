<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations;

use OriPhpstan\Nette\Latte\Declarations\CommonClassAncestor;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\AncestorContract;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\AncestorLeft;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\AncestorMiddle;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\AncestorRight;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\AncestorRoot;
use Tests\OriPhpstan\Nette\Unit\Latte\Declarations\Fixtures\AncestorUnrelated;

/** The widening the multi-renderer merge folds with: the deepest common class ancestor. */
final class CommonClassAncestorTest extends BaseTestCase
{

	public static function setUpBeforeClass(): void
	{
		PHPStanTestCase::getContainer();
	}

	public function testEqualTypesAreReturnedVerbatim(): void
	{
		self::assertSame('array<stdClass>', CommonClassAncestor::of('array<stdClass>', 'array<stdClass>'));
	}

	public function testSiblingsWidenToTheirSharedParent(): void
	{
		self::assertSame(
			'\\' . AncestorMiddle::class,
			CommonClassAncestor::of('\\' . AncestorLeft::class, '\\' . AncestorRight::class),
		);
	}

	public function testSubclassAndAncestorWidenToTheAncestor(): void
	{
		self::assertSame(
			'\\' . AncestorRoot::class,
			CommonClassAncestor::of('\\' . AncestorLeft::class, '\\' . AncestorRoot::class),
		);
	}

	public function testSharedInterfaceIsNotACommonAncestor(): void
	{
		self::assertSame(
			'mixed',
			CommonClassAncestor::of('\\' . AncestorContract::class, '\\' . AncestorLeft::class),
		);
		self::assertSame(
			'mixed',
			CommonClassAncestor::of('\\' . AncestorLeft::class, '\\' . AncestorContract::class),
		);
	}

	public function testAncestorPassedFirstIsNotDoubleBackslashed(): void
	{
		self::assertSame(
			'\\' . AncestorRoot::class,
			CommonClassAncestor::of('\\' . AncestorRoot::class, '\\' . AncestorLeft::class),
		);
	}

	public function testLeadingBackslashIsNotSignificantOnInput(): void
	{
		self::assertSame(
			'\\' . AncestorMiddle::class,
			CommonClassAncestor::of(AncestorLeft::class, '\\' . AncestorRight::class),
		);
	}

	public function testUnrelatedClassesHaveNoCommonAncestor(): void
	{
		self::assertSame(
			'mixed',
			CommonClassAncestor::of('\\' . AncestorLeft::class, '\\' . AncestorUnrelated::class),
		);
	}

	public function testNonClassTypesHaveNoCommonAncestor(): void
	{
		self::assertSame('mixed', CommonClassAncestor::of('\stdClass[]', 'array<stdClass>'));
		self::assertSame('mixed', CommonClassAncestor::of('string', 'int'));
	}

	public function testMixedAbsorbs(): void
	{
		self::assertSame('mixed', CommonClassAncestor::of('mixed', '\\' . AncestorLeft::class));
		self::assertSame('mixed', CommonClassAncestor::of('\\' . AncestorLeft::class, 'mixed'));
	}

	public function testArgumentOrderDoesNotMatter(): void
	{
		self::assertSame(
			CommonClassAncestor::of('\\' . AncestorLeft::class, '\\' . AncestorRight::class),
			CommonClassAncestor::of('\\' . AncestorRight::class, '\\' . AncestorLeft::class),
		);
	}

	public function testFoldIsAssociative(): void
	{
		$left = '\\' . AncestorLeft::class;
		$right = '\\' . AncestorRight::class;
		$root = '\\' . AncestorRoot::class;

		self::assertSame(
			CommonClassAncestor::of(CommonClassAncestor::of($left, $right), $root),
			CommonClassAncestor::of($left, CommonClassAncestor::of($right, $root)),
		);
	}

}
