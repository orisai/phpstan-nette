<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Declarations;

use OriPhpstan\Nette\Latte\Declarations\ClassNameScope;
use OriPhpstan\Nette\Latte\Declarations\PhpDocTypeQualifier;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

// PHPStan's own type keywords stay as they are where a type is qualified for a template; a recursive type's binder and
// its references (PHPStan 2.4, phpstan-src#7257) are keywords, not classes.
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
