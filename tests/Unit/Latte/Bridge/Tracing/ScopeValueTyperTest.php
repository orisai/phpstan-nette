<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Closure;
use OriPhpstan\Nette\Latte\Bridge\Tracing\ScopeValueTyper;
use PHPStan\Analyser\ExpressionResultStorage;
use PHPStan\Analyser\InternalStatementResult;
use PHPStan\Analyser\MutatingScope;
use PHPStan\Analyser\NodeScopeResolver;
use PHPStan\Analyser\ValueDependencyCollector;
use PHPStan\Dependency\DependencyResolver;
use PHPStan\Dependency\ResolvedDependencies;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ErrorType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StaticType;
use PHPStan\Type\StringType;
use PHPStan\Type\UnionType;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function class_exists;
use function method_exists;
use function property_exists;

final class ScopeValueTyperTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testDescriptionsAreTypesTheTemplateCanDeclare(): void
	{
		self::assertSame(
			'int|string',
			ScopeValueTyper::describe(new UnionType([new IntegerType(), new StringType()])),
		);
		self::assertSame(
			stdClass::class,
			ScopeValueTyper::describe(
				new StaticType(self::createReflectionProvider()->getClass(stdClass::class)),
			),
		);
		self::assertSame(
			"1|'x'",
			ScopeValueTyper::describe(new UnionType([new ConstantStringType('x'), new ConstantIntegerType(1)])),
		);
		self::assertSame('mixed', ScopeValueTyper::describe(new NeverType()));
		self::assertSame('mixed', ScopeValueTyper::describe(new ErrorType()));
		self::assertSame('mixed', ScopeValueTyper::describe(new ObjectType('class@anonymous/a.php:3$0')));
		self::assertSame('array<mixed>', ScopeValueTyper::describe(new ArrayType(new MixedType(), new MixedType())));
		self::assertSame(
			'array<int, mixed>',
			ScopeValueTyper::describe(new ArrayType(new IntegerType(), new MixedType())),
		);
		self::assertSame('mixed', ScopeValueTyper::describe(new ObjectType(Closure::class)));
		self::assertSame(
			'string|false',
			ScopeValueTyper::describe(
				self::getContainer()->getByType(TypeStringResolver::class)->resolve(
					'($throw is true ? string : string|false)',
				),
			),
		);
	}

	// The PHPStan internals the per-body scope pass reaches (docs/internals/supported-versions.md lists them for the
	// review of a release): a release dropping one fails here, not as a template typed mixed.
	public function testThePhpstanInternalsThePassReachesExist(): void
	{
		$methods = [
			NodeScopeResolver::class => [
				'processStmtNodesInternal',
				'processFileNodes',
				'suspendNodeGatherers',
				'restoreNodeGatherers',
			],
			MutatingScope::class => ['toWalkScope', 'pushExpressionResultStorage', 'popExpressionResultStorage', 'enterTrait'],
			InternalStatementResult::class => ['getDependencies'],
			DependencyResolver::class => ['resolveFileDependencies'],
			ResolvedDependencies::class => ['getFileDependencies', 'getUsedTraitFileDependencies', 'getClassReflections'],
			ValueDependencyCollector::class => ['startFile', 'finishFile', 'noteClassDependency', 'getExtension'],
			TypeStringResolver::class => ['resolve'],
		];
		foreach ($methods as $class => $names) {
			foreach ($names as $name) {
				self::assertTrue(method_exists($class, $name), $class . '::' . $name . '()');
			}
		}

		foreach (['analysedFile', 'values', 'dependents', 'dependedOnClasses', 'collectedDataRuleValues'] as $property) {
			self::assertTrue(property_exists(ValueDependencyCollector::class, $property), $property);
		}

		self::assertTrue(class_exists(ExpressionResultStorage::class));
	}

}
