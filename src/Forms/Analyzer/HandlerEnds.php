<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Analyzer;

use Nette\Application\UI\Component;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Exit_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Block;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\NodeFinder;
use PHPStan\Analyser\OutOfClassScope;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassMemberAccessAnswerer;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\NamespaceAnswerer;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ConditionalType;
use PHPStan\Type\ConditionalTypeForParameter;
use PHPStan\Type\NeverType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Throwable;
use function count;
use function is_string;
use function strtolower;

// Whether a click handler ends the request on every path (HAPPENS), on some (MAYBE) or on none the analysis can read
// (NEVER): a throw, exit, or a call of a method that never returns (`@return never`: redirect(), redirectUrl(),
// forward(), sendResponse(), sendJson(), sendPayload(), terminate(), error()). A handler whose body cannot be read
// may continue.
final class HandlerEnds
{

	private ReflectionProvider $reflectionProvider;

	private Parser $parser;

	private DependencyRecorder $recorder;

	public function __construct(ReflectionProvider $reflectionProvider, Parser $parser, DependencyRecorder $recorder)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->parser = $parser;
		$this->recorder = $recorder;
	}

	public function ofHandler(Expr $handler, Scope $scope): string
	{
		return $this->ofHandlerIn($handler, $scope->isInClass() ? $scope->getClassReflection() : null, $scope);
	}

	// A handler written in a body of the class, read where no scope is at hand (the traced form shapes).
	public function ofHandlerOf(Expr $handler, ?ClassReflection $owner): string
	{
		return $this->ofHandlerIn($handler, $owner, new OutOfClassScope());
	}

	private function ofHandlerIn(Expr $handler, ?ClassReflection $owner, ClassMemberAccessAnswerer $scope): string
	{
		$function = $this->handlerFunction($handler, $owner);
		if ($function === null) {
			return Certainty::NEVER;
		}

		$params = [];
		foreach ($function->getParams() as $param) {
			if ($param->var instanceof Variable && is_string($param->var->name) && $param->type instanceof Name) {
				$params[$param->var->name] = $param->type->toString();
			}
		}

		$stmts = $function instanceof ArrowFunction
			? [new Expression($function->expr)]
			: $function->getStmts() ?? [];
		[$all, $some] = $this->stmts($stmts, $owner, $params, $scope);

		return $all ? Certainty::HAPPENS : ($some ? Certainty::MAYBE : Certainty::NEVER);
	}

	private function handlerFunction(Expr $handler, ?ClassReflection $owner): ?FunctionLike
	{
		if ($handler instanceof Closure || $handler instanceof ArrowFunction) {
			return $handler;
		}

		$method = null;
		if (
			$handler instanceof Array_
			&& count($handler->items) === 2
			&& $handler->items[0]->value instanceof Variable
			&& $handler->items[0]->value->name === 'this'
			&& $handler->items[1]->value instanceof String_
		) {
			$method = $handler->items[1]->value->value;
		} elseif (
			$handler instanceof MethodCall
			&& $handler->isPartialFunctionApplication()
			&& $handler->var instanceof Variable
			&& $handler->var->name === 'this'
			&& $handler->name instanceof Identifier
		) {
			$method = $handler->name->toString();
		}

		if ($method === null || $owner === null || !$owner->hasNativeMethod($method)) {
			return null;
		}

		$declaring = $owner->getNativeMethod($method)->getDeclaringClass();
		$file = $declaring->getFileName();
		if ($file === null) {
			return null;
		}

		$this->recorder->record($file);
		try {
			$ast = $this->parser->parseFile($file);
		} catch (Throwable $e) {
			return null;
		}

		foreach ((new NodeFinder())->findInstanceOf($ast, ClassLike::class) as $class) {
			if ($class->namespacedName === null || $class->namespacedName->toString() !== $declaring->getName()) {
				continue;
			}

			return $class->getMethod($method);
		}

		return null;
	}

	/**
	 * @param array<Stmt> $stmts
	 * @param array<string, string> $params
	 * @return array{bool, bool, bool} ends on every path, ends on some path, returns on some path
	 */
	private function stmts(
		array $stmts,
		?ClassReflection $owner,
		array $params,
		ClassMemberAccessAnswerer $scope
	): array
	{
		$some = false;
		$returned = false;
		foreach ($stmts as $stmt) {
			[$all, $stmtSome, $stmtReturned] = $this->stmt($stmt, $owner, $params, $scope);
			$some = $some || $stmtSome;
			if ($all) {
				return [!$returned, true, $returned];
			}

			$returned = $returned || $stmtReturned;
		}

		return [false, $some, $returned];
	}

	/**
	 * @param array<string, string> $params
	 * @return array{bool, bool, bool}
	 */
	private function stmt(Stmt $stmt, ?ClassReflection $owner, array $params, ClassMemberAccessAnswerer $scope): array
	{
		if ($stmt instanceof Return_) {
			return [false, false, true];
		}

		if ($stmt instanceof Block) {
			return $this->stmts($stmt->stmts, $owner, $params, $scope);
		}

		if ($stmt instanceof Expression) {
			if ($this->endsAlways($stmt->expr, $owner, $params, $scope)) {
				return [true, true, false];
			}

			return [false, $this->endsSomewhere([$stmt], $owner, $params, $scope), false];
		}

		if ($stmt instanceof If_) {
			$branches = [$stmt->stmts];
			foreach ($stmt->elseifs as $elseif) {
				$branches[] = $elseif->stmts;
			}

			$branches[] = $stmt->else !== null ? $stmt->else->stmts : null;

			return $this->branches($branches, $owner, $params, $scope);
		}

		if ($stmt instanceof TryCatch) {
			$branches = [$stmt->stmts];
			foreach ($stmt->catches as $catch) {
				$branches[] = $catch->stmts;
			}

			[$all, $some, $returned] = $this->branches($branches, $owner, $params, $scope);
			if ($stmt->finally !== null) {
				[$finallyAll, $finallySome, $finallyReturned] = $this->stmts(
					$stmt->finally->stmts,
					$owner,
					$params,
					$scope,
				);

				return [$all || $finallyAll, $some || $finallySome, $returned || $finallyReturned];
			}

			return [$all, $some, $returned];
		}

		$inner = (new NodeFinder())->findFirst(
			[$stmt],
			static fn (Node $node): bool => $node instanceof Return_,
		);

		return [false, $this->endsSomewhere([$stmt], $owner, $params, $scope), $inner !== null];
	}

	/**
	 * @param list<array<Stmt>|null> $branches
	 * @param array<string, string> $params
	 * @return array{bool, bool, bool}
	 */
	private function branches(
		array $branches,
		?ClassReflection $owner,
		array $params,
		ClassMemberAccessAnswerer $scope
	): array
	{
		$all = true;
		$some = false;
		$returned = false;
		foreach ($branches as $branch) {
			if ($branch === null) {
				$all = false;

				continue;
			}

			[$branchAll, $branchSome, $branchReturned] = $this->stmts($branch, $owner, $params, $scope);
			$all = $all && $branchAll;
			$some = $some || $branchSome;
			$returned = $returned || $branchReturned;
		}

		return [$all, $some, $returned];
	}

	/**
	 * @param array<Node> $nodes
	 * @param array<string, string> $params
	 */
	private function endsSomewhere(
		array $nodes,
		?ClassReflection $owner,
		array $params,
		ClassMemberAccessAnswerer $scope
	): bool
	{
		$found = (new NodeFinder())->findFirst(
			$nodes,
			fn (Node $node): bool => $node instanceof Expr
				&& !$node instanceof Closure
				&& !$node instanceof ArrowFunction
				&& $this->endsAlways($node, $owner, $params, $scope),
		);

		return $found !== null;
	}

	/**
	 * @param array<string, string> $params
	 */
	private function endsAlways(
		Expr $expr,
		?ClassReflection $owner,
		array $params,
		ClassMemberAccessAnswerer $scope
	): bool
	{
		if ($expr instanceof Throw_ || $expr instanceof Exit_) {
			return true;
		}

		if (
			($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall)
			&& $expr->name instanceof Identifier
			&& !$expr->isPartialFunctionApplication()
		) {
			return $this->neverReturns(
				$this->classOf($expr->var, $owner, $params, $scope),
				$expr->name->toString(),
				$scope,
			);
		}

		if ($expr instanceof StaticCall && $expr->name instanceof Identifier && $expr->class instanceof Name) {
			$named = strtolower($expr->class->toString());
			if ($named === 'parent') {
				$class = $owner !== null ? $owner->getParentClass() : null;
			} elseif ($named === 'self' || $named === 'static') {
				$class = $owner;
			} else {
				$class = $this->classNamed($expr->class->toString());
			}

			return $this->neverReturns($class, $expr->name->toString(), $scope);
		}

		if ($expr instanceof FuncCall && $expr->name instanceof Name) {
			$namespace = $scope instanceof NamespaceAnswerer ? $scope : null;
			if (!$this->reflectionProvider->hasFunction($expr->name, $namespace)) {
				return false;
			}

			foreach ($this->reflectionProvider->getFunction($expr->name, $namespace)->getVariants() as $variant) {
				if (!self::isNever($variant->getReturnType())) {
					return false;
				}
			}

			return true;
		}

		return false;
	}

	private function neverReturns(?ClassReflection $class, string $method, ClassMemberAccessAnswerer $scope): bool
	{
		if ($class === null || !$class->hasMethod($method)) {
			return false;
		}

		$reflection = $class->getMethod($method, $scope);
		if (
			strtolower($method) === 'error'
			&& $reflection->getDeclaringClass()->getName() === Component::class
		) {
			return true;
		}

		foreach ($reflection->getVariants() as $variant) {
			if (!self::isNever($variant->getReturnType())) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<string, string> $params
	 */
	private function classOf(
		Expr $expr,
		?ClassReflection $owner,
		array $params,
		ClassMemberAccessAnswerer $scope
	): ?ClassReflection
	{
		if ($expr instanceof Variable && is_string($expr->name)) {
			return $expr->name === 'this' ? $owner : $this->classNamed($params[$expr->name] ?? null);
		}

		if (
			($expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch)
			&& $expr->name instanceof Identifier
		) {
			$class = $this->classOf($expr->var, $owner, $params, $scope);
			$name = $expr->name->toString();
			if ($class === null || !$class->hasInstanceProperty($name)) {
				return null;
			}

			return $this->classOfType($class->getInstanceProperty($name, $scope)->getReadableType());
		}

		if (
			($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall)
			&& $expr->name instanceof Identifier
			&& !$expr->isPartialFunctionApplication()
		) {
			$class = $this->classOf($expr->var, $owner, $params, $scope);
			$name = $expr->name->toString();
			if ($class === null || !$class->hasMethod($name)) {
				return null;
			}

			$variants = $class->getMethod($name, $scope)->getVariants();

			return count($variants) === 1 ? $this->classOfType($variants[0]->getReturnType()) : null;
		}

		return null;
	}

	private function classOfType(Type $type): ?ClassReflection
	{
		if ($type instanceof ConditionalType || $type instanceof ConditionalTypeForParameter) {
			$type = TypeCombinator::union($type->getIf(), $type->getElse());
		}

		$names = TypeCombinator::removeNull($type)->getObjectClassNames();

		return count($names) === 1 ? $this->classNamed($names[0]) : null;
	}

	private function classNamed(?string $name): ?ClassReflection
	{
		if ($name === null || !$this->reflectionProvider->hasClass($name)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($name);
		$file = $class->getFileName();
		if ($file !== null) {
			$this->recorder->record($file);
		}

		return $class;
	}

	private static function isNever(Type $type): bool
	{
		return $type instanceof NeverType && $type->isExplicit();
	}

}
