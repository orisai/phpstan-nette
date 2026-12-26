<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use Nette\InvalidArgumentException;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt\Catch_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use function is_array;

/**
 * Whether PHPStan's own narrowing of the scope guards a child read: isset() of the read, or a non-throwing read
 * compared with null or checked by instanceof, around the read or before it with an early return.
 */
final class ExistenceGuard
{

	/** What nette/component-model throws for a child it does not hold, on every supported line. */
	public const THROWN = InvalidArgumentException::class;

	public static function guarded(Expr $receiver, Expr $nameExpr, Scope $scope): bool
	{
		if ($scope->hasExpressionType(new ArrayDimFetch($receiver, $nameExpr))->yes()) {
			return true;
		}

		// The scope keys an expression by its spelling: `false` resolved in a file without a namespace (a compiled
		// template) is `\false`.
		foreach ([new Name('false'), new FullyQualified('false')] as $false) {
			$check = new MethodCall(
				$receiver,
				new Identifier('getComponent'),
				[new Arg($nameExpr), new Arg(new ConstFetch($false))],
			);
			if ($scope->hasExpressionType($check)->yes() && $scope->getType($check)->isNull()->no()) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a read that may fail is no finding: it is caught, or the code before it has passed a read of the same
	 * child. One that certainly fails still is.
	 *
	 * @param OverriddenReads|null $overridden null where the overrides of offsetGet() are not known
	 */
	public static function handled(
		Expr $read,
		Scope $scope,
		ReflectionProvider $reflectionProvider,
		?OverriddenReads $overridden
	): bool
	{
		if (self::caught($read, $scope, $reflectionProvider)) {
			return true;
		}

		if ($read->getAttribute(AskedReadNodeVisitor::ATTRIBUTE) !== true) {
			return false;
		}

		$child = ChildRead::of($read);

		return $child !== null && PassedReads::isPassed(
			$child[0],
			$child[1],
			ChildRead::isByOffset($read),
			$scope,
			$overridden,
		);
	}

	/** Whether a read is inside a try whose catch catches what the component model throws for a missing child. */
	public static function caught(Node $read, Scope $scope, ReflectionProvider $reflectionProvider): bool
	{
		$caught = $read->getAttribute(CaughtReadNodeVisitor::ATTRIBUTE);
		if (!is_array($caught) || !$reflectionProvider->hasClass(self::THROWN)) {
			return false;
		}

		$thrown = $reflectionProvider->getClass(self::THROWN);
		foreach ($caught as $catch) {
			if (!$catch instanceof Catch_) {
				continue; // @codeCoverageIgnore CaughtReadMarker stores only catch clauses
			}

			foreach ($catch->types as $class) {
				if ($thrown->is($scope->resolveName($class))) {
					return true;
				}
			}
		}

		return false;
	}

}
