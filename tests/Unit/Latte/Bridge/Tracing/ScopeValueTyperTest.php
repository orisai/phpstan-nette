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
use PHPStan\DependencyInjection\BleedingEdgeToggle;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\PhpDocParser\Ast\Type\IdentifierTypeNode;
use PHPStan\PhpDocParser\Ast\Type\TypeNode;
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
use PHPStan\Type\VerbosityLevel;
use stdClass;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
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

	public function testADescriptionIsJudgedAgainstEveryTypeWritingIt(): void
	{
		$typer = ScopeValueTypers::create(self::getContainer());

		self::assertSame('mixed', $typer->describeReadable(new NeverType()));
		self::assertSame('mixed', $typer->describeReadable(new ObjectType('class@anonymous/a.php:3$0')));
		self::assertSame(stdClass::class, $typer->describeReadable(new ObjectType(stdClass::class)));
		self::assertSame(
			stdClass::class,
			$typer->describeReadable(new StaticType(self::createReflectionProvider()->getClass(stdClass::class))),
		);
	}

	/** The PHPStan internals the per-body scope pass reaches exist. */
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

	/**
	 * A description read back is the type the scope gave: sealed shapes, lists, optional and nested keys, class
	 * strings, ranges, literals, non-empty types.
	 */
	public function testADescriptionReadBackIsTheSameType(): void
	{
		$resolver = self::getContainer()->getByType(TypeStringResolver::class);
		BleedingEdgeToggle::withBleedingEdge(true, static function () use ($resolver): void {
			foreach ([
				"array{ArrayObject, 'count'}",
				'list<int>',
				'non-empty-list<non-empty-string>',
				'array{a?: int, b: list<string>}',
				'array{a: array{b: 1}}',
				'class-string<ArrayObject>',
				'int<1, 5>',
				'non-empty-array<string, int>',
				"1|'x'",
				'array{}',
			] as $description) {
				$type = $resolver->resolve($description);
				self::assertSame($description, ScopeValueTyper::describe($type));
				$readBack = $resolver->resolve(ScopeValueTyper::describe($type));
				self::assertTrue($readBack->equals($type), $description);
				self::assertSame($type->isCallable()->describe(), $readBack->isCallable()->describe(), $description);
			}

			self::assertTrue($resolver->resolve("array{ArrayObject, 'count'}")->isCallable()->yes());
		});
	}

	/**
	 * A description is kept only when it reads back as a supertype of what it describes, so a type alias read as a
	 * class becomes mixed.
	 */
	public function testADescriptionReadingBackAsAnotherTypeIsMixed(): void
	{
		$resolver = self::getContainer()->getByType(TypeStringResolver::class);
		foreach (['ItemAliasNamingNoClass', stdClass::class, 'list<ItemAliasNamingNoClass>'] as $printed) {
			$type = new class ($printed) extends StringType {

				private string $printed;

				public function __construct(string $printed)
				{
					parent::__construct();
					$this->printed = $printed;
				}

				public function describe(VerbosityLevel $level): string
				{
					return $this->printed;
				}

				public function toPhpDocNode(): TypeNode
				{
					return new IdentifierTypeNode($this->printed);
				}

			};
			self::assertSame($printed, ScopeValueTyper::describe($type), $printed);
			self::assertSame('mixed', ScopeValueTyper::describe($type, $resolver), $printed);
		}

		$listOfInts = $resolver->resolve('list<int>');
		self::assertSame('list<int>', ScopeValueTyper::describe($listOfInts, $resolver));
	}

}
