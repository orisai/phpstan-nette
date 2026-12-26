<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Scope;

use Nette\ComponentModel\IContainer;
use OriPhpstan\Nette\Component\Shape\AskedReadNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ChildRead;
use OriPhpstan\Nette\Component\Shape\ExistenceCheckMarkingNodeVisitor;
use OriPhpstan\Nette\Component\Shape\ExistenceGuard;
use OriPhpstan\Nette\Component\Shape\PassedReads;
use OriPhpstan\Nette\Component\Shape\TagReads;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\ExpressionContext;
use PHPStan\Analyser\ExpressionResult;
use PHPStan\Analyser\ExpressionResultStorage;
use PHPStan\Analyser\ExprHandler;
use PHPStan\Analyser\ExprHandler\ArrayDimFetchHandler;
use PHPStan\Analyser\ExprHandler\Helper\DefaultNarrowingHelper;
use PHPStan\Analyser\ExprHandler\MethodCallHandler;
use PHPStan\Analyser\ExprHandler\StaticCallHandler;
use PHPStan\Analyser\MutatingScope;
use PHPStan\Analyser\NodeScopeResolver;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;

/**
 * PHPStan's own handling of an offset, a method call and a static call, whose scope after a throwing read of a child
 * has the read passed.
 *
 * @implements ExprHandler<ArrayDimFetch|MethodCall|StaticCall>
 */
final class PassedReadHandler implements ExprHandler
{

	private ArrayDimFetchHandler $offsets;

	private MethodCallHandler $methods;

	private StaticCallHandler $statics;

	private DefaultNarrowingHelper $narrowing;

	private OverriddenReads $overridden;

	private ReflectionProvider $reflectionProvider;

	private ObjectType $container;

	public function __construct(
		ArrayDimFetchHandler $offsets,
		MethodCallHandler $methods,
		StaticCallHandler $statics,
		DefaultNarrowingHelper $narrowing,
		OverriddenReads $overridden,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->offsets = $offsets;
		$this->methods = $methods;
		$this->statics = $statics;
		$this->narrowing = $narrowing;
		$this->overridden = $overridden;
		$this->reflectionProvider = $reflectionProvider;
		$this->container = new ObjectType(IContainer::class);
	}

	public function supports(Expr $expr): bool
	{
		return $this->offsets->supports($expr) || $this->methods->supports($expr) || $this->statics->supports($expr);
	}

	public function processExpr(
		NodeScopeResolver $nodeScopeResolver,
		Stmt $stmt,
		Expr $expr,
		MutatingScope $scope,
		ExpressionResultStorage $storage,
		callable $nodeCallback,
		ExpressionContext $context
	): ExpressionResult
	{
		if ($expr instanceof StaticCall) {
			$result = $this->statics->processExpr(
				$nodeScopeResolver,
				$stmt,
				$expr,
				$scope,
				$storage,
				$nodeCallback,
				$context,
			);
			$reads = $expr->getAttribute(TagReads::ATTRIBUTE);

			return $reads instanceof TagReads
				? $result->withScope($this->afterTag($expr, $reads, $result->getScope()))
				: $result;
		}

		$result = $expr instanceof MethodCall
			? $this->methods->processExpr($nodeScopeResolver, $stmt, $expr, $scope, $storage, $nodeCallback, $context)
			: $this->offsets->processExpr($nodeScopeResolver, $stmt, $expr, $scope, $storage, $nodeCallback, $context);
		$read = $expr->getAttribute(AskedReadNodeVisitor::ATTRIBUTE) === true ? ChildRead::of($expr) : null;
		if (
			$read === null
			|| $context->isUnsetTarget()
			|| $expr->getAttribute(ExistenceCheckMarkingNodeVisitor::ATTRIBUTE) === true
			|| ($expr instanceof ArrayDimFetch && $scope->isUndefinedExpressionAllowed($expr))
		) {
			return $result;
		}

		[$receiver, $name, $throw] = $read;
		$received = $storage->findExpressionResult($receiver);
		$after = $result->getScope();
		if (
			$received === null
			|| !$this->container->isSuperTypeOf($received->getType())->yes()
			|| $received->containsNullsafe()
			|| ($throw !== null && !$after->getType($throw)->isTrue()->yes())
			|| !$this->narrowing->isSubjectValueRemembered($received, $receiver)
			|| ExistenceGuard::caught($expr, $scope, $this->reflectionProvider)
		) {
			return $result;
		}

		return $result->withScope(
			PassedReads::pass($receiver, $name, $after, !$this->overridden->mayRunOverride($expr, $scope)),
		);
	}

	private function afterTag(StaticCall $tag, TagReads $reads, MutatingScope $scope): MutatingScope
	{
		$name = $tag->args[0] ?? null;
		if (
			$name instanceof Arg
			&& $tag->getAttribute(AskedReadNodeVisitor::ATTRIBUTE) === true
			&& !ExistenceGuard::caught($tag, $scope, $this->reflectionProvider)
		) {
			foreach ($reads->getPassing() as $receiver) {
				$read = new ArrayDimFetch($receiver, $name->value);
				$held = !$reads->isByOffset() || !$this->overridden->mayRunOverride($read, $scope);
				$scope = PassedReads::pass($receiver, $name->value, $scope, $held);
			}
		}

		return $reads->getBinds() === null
			? $scope
			: $scope->invalidateExpression(new Variable($reads->getBinds()), true);
	}

}
