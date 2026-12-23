<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Support;

use OriPhpstan\Nette\Forms\Rule\FormExistenceCheckConstantRule;
use OriPhpstan\Nette\Forms\Rule\FormShapeUnknownAccessRule;
use OriPhpstan\Nette\Latte\Rule\LatteInternalAccessRule;
use OriPhpstan\Nette\Latte\Rule\LatteVarTypeExpressionRule;
use OriPhpstan\Nette\Support\Tag\TagOverrideRule;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Node\InClassNode;
use PHPStan\Rules\MultipleNodeTypesRule;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;

/** The rules filtering a broad node type for a few classes register for those classes only (PHPStan 2.3). */
final class RuleNodeTypesTest extends BaseTestCase
{

	/**
	 * @param class-string $rule
	 * @param non-empty-list<class-string> $nodeTypes
	 *
	 * @dataProvider provideRules
	 */
	public function testTheRuleIsDispatchedForTheNodesItHandlesOnly(string $rule, array $nodeTypes): void
	{
		$instance = (new ReflectionClass($rule))->newInstanceWithoutConstructor();

		self::assertInstanceOf(MultipleNodeTypesRule::class, $instance);
		self::assertSame($nodeTypes, $instance->getNodeTypes());
	}

	/**
	 * @return iterable<string, array{class-string, non-empty-list<class-string>}>
	 */
	public static function provideRules(): iterable
	{
		yield 'LatteInternalAccessRule' => [LatteInternalAccessRule::class, [MethodCall::class, PropertyFetch::class]];
		yield 'FormShapeUnknownAccessRule' => [
			FormShapeUnknownAccessRule::class,
			[PropertyFetch::class, ArrayDimFetch::class, MethodCall::class],
		];

		yield 'FormExistenceCheckConstantRule' => [
			FormExistenceCheckConstantRule::class,
			[Isset_::class, Empty_::class, MethodCall::class, Coalesce::class],
		];

		yield 'LatteVarTypeExpressionRule' => [LatteVarTypeExpressionRule::class, [Expression::class, Foreach_::class]];
		yield 'TagOverrideRule' => [TagOverrideRule::class, [InClassNode::class, InClassMethodNode::class]];
	}

}
