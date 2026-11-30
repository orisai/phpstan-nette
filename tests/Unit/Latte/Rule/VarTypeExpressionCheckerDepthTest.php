<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Rule;

use OriPhpstan\Nette\Latte\Rule\VarTypeExpressionChecker;
use PHPStan\Analyser\ScopeContext;
use PHPStan\Analyser\ScopeFactory;
use PHPStan\PhpDoc\TypeNodeResolver;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ArrayType;
use PHPStan\Type\FileTypeMapper;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

// The widening check without reportAnyTypeWideningInVarType descends into the values of iterable types: a type whose
// values nest without end (what a recursive alias `R = list<list<R>>` is) ends at the depth cap instead of looping.
final class VarTypeExpressionCheckerDepthTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testEndlesslyNestedIterablesEndAtTheCap(): void
	{
		$checker = new VarTypeExpressionChecker(
			self::getContainer()->getByType(TypeNodeResolver::class),
			self::getContainer()->getByType(FileTypeMapper::class),
			true,
			false,
		);
		$scope = self::getContainer()->getByType(ScopeFactory::class)->create(ScopeContext::create(__FILE__));
		$method = new ReflectionMethod($checker, 'isValidSuperType');
		$method->setAccessible(true);

		$result = $method->invoke($checker, $scope, self::alternating(), self::alternating());

		self::assertTrue($result->yes());
	}

	private static function alternating(): Type
	{
		$ints = new class (new IntegerType(), new MixedType()) extends ArrayType {

			public ?Type $next = null;

			public function getIterableValueType(): Type
			{
				return $this->next ?? parent::getIterableValueType();
			}

		};
		$strings = new class (new StringType(), new MixedType()) extends ArrayType {

			public ?Type $next = null;

			public function getIterableValueType(): Type
			{
				return $this->next ?? parent::getIterableValueType();
			}

		};
		$ints->next = $strings;
		$strings->next = $ints;

		return $ints;
	}

}
