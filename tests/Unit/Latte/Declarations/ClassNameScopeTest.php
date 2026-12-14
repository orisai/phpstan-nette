<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations;

use OriPhpstan\Nette\Latte\Declarations\ClassNameScope;
use OriPhpstan\Nette\Latte\Declarations\PhpDocTypeQualifier;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

/**
 * PHPStan's type keywords and a recursive type's binder and references stay unqualified where a type is qualified for a
 * template.
 */
final class ClassNameScopeTest extends BaseTestCase
{

	public function testRecursiveTypeKeywordsAreNoClasses(): void
	{
		$scope = ClassNameScope::global();

		self::assertSame('__recursive', $scope->resolveTypeName('__recursive'));
		self::assertSame('__recursion', $scope->resolveTypeName('__recursion'));
		self::assertSame('__Recursive', $scope->resolveTypeName('__Recursive'));
		self::assertSame(
			'__recursive<array{title: string, children: list<__recursion>}>',
			PhpDocTypeQualifier::qualify('__recursive<array{title: string, children: list<__recursion>}>', $scope),
		);
		self::assertSame(
			'__recursive<list<__recursive<array{up: __recursion<2>, item: \Item}>>>',
			PhpDocTypeQualifier::qualify(
				'__recursive<list<__recursive<array{up: __recursion<2>, item: Item}>>>',
				$scope,
			),
		);
	}

}
