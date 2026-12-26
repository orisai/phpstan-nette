<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use Closure;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\MutatingScope;
use PHPStan\Analyser\Scope;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Constant\ConstantBooleanType;
use function array_map;
use function array_pop;
use function array_slice;
use function count;
use function is_string;

/**
 * The reads of children a scope has passed: each returned the component or threw, so the component exists after it.
 */
final class PassedReads
{

	/** In any way: an override of offsetGet() may have given a component getComponent() of the container lacks. */
	private const READ = 'read';

	/** By getComponent(), which the container certainly answers itself. */
	private const HELD = 'held';

	/** @var (Closure(MutatingScope, MutatingScope): void)|null */
	private static ?Closure $share = null;

	private function __construct()
	{
	}

	/**
	 * The scope after a read that throws for a missing child, with every component the name leads through.
	 *
	 * @param bool $byOffset whether the read is by offsetGet(), not by getComponent()
	 */
	public static function pass(Expr $receiver, Expr $nameExpr, MutatingScope $scope, bool $byOffset): MutatingScope
	{
		$type = null;
		$passed = $scope;
		foreach (self::segments($nameExpr, $scope) as $index => $segment) {
			foreach ($byOffset && $index === 0 ? [self::READ] : [self::READ, self::HELD] as $mark) {
				$read = self::read($receiver, $segment, $mark, $scope);
				if ($passed->hasExpressionType($read)->yes()) {
					continue;
				}

				$type ??= new ConstantBooleanType(true);
				$passed = $passed->specifyExpressionType($read, $type, $type, TrinaryLogic::createYes());
			}

			$receiver = self::below($receiver, $segment);
		}

		if ($passed !== $scope) {
			$passed->resolvedTypes = $scope->resolvedTypes;
			self::shareNativeTypes($scope, $passed);
		}

		return $passed;
	}

	/** Gives both scopes one scope of native types, which a passed read changes no answer of. */
	private static function shareNativeTypes(MutatingScope $from, MutatingScope $to): void
	{
		self::$share ??= Closure::bind(static function (MutatingScope $from, MutatingScope $to): void {
			$to->scopeWithPromotedNativeTypes = $from->doNotTreatPhpDocTypesAsCertain();
		}, null, MutatingScope::class);
		(self::$share)($from, $to);
	}

	/**
	 * Whether every path to the scope passed a read of the child.
	 *
	 * @param bool $byOffset whether the read asking is by offsetGet(), not by getComponent()
	 * @param OverriddenReads|null $overridden null where the overrides of offsetGet() are not known
	 */
	public static function isPassed(
		Expr $receiver,
		Expr $nameExpr,
		bool $byOffset,
		Scope $scope,
		?OverriddenReads $overridden
	): bool
	{
		$segments = self::segments($nameExpr, $scope);

		return $segments !== [] && self::holds($receiver, $segments, $byOffset, $scope, $overridden);
	}

	/**
	 * @return int how many of the components the name of a read by offsetGet() leads through are passed, counted from
	 *   the receiver
	 */
	public static function depth(Expr $receiver, Expr $nameExpr, Scope $scope, OverriddenReads $overridden): int
	{
		$segments = self::segments($nameExpr, $scope);
		for ($depth = count($segments); $depth > 0; $depth--) {
			if (self::holds($receiver, array_slice($segments, 0, $depth), true, $scope, $overridden)) {
				return $depth;
			}
		}

		return 0;
	}

	/**
	 * The names a joined name is made of, a value in it as the expression, up to one no later read is sure to repeat.
	 *
	 * @return list<string|Expr>
	 */
	public static function segments(Expr $nameExpr, Scope $scope): array
	{
		if ($nameExpr instanceof String_) {
			return ComponentPath::split($nameExpr->value);
		}

		$names = ComponentPath::offsetNames($scope->getType($nameExpr));
		if (count($names) === 1) {
			return ComponentPath::split($names[0]);
		}

		$segments = [[]];
		foreach (self::parts($nameExpr) as $part) {
			$literals = is_string($part) ? ComponentPath::split($part) : [$part];
			foreach ($literals as $index => $literal) {
				if ($index > 0) {
					$segments[] = [];
				}

				if ($literal !== '') {
					$segments[count($segments) - 1][] = $literal;
				}
			}
		}

		$joined = [];
		foreach ($segments as $parts) {
			$segment = self::join($parts);
			if ($segment === null) {
				break;
			}

			$joined[] = $segment;
		}

		return $joined;
	}

	/**
	 * @param list<string|Expr> $parts
	 * @return string|Expr|null
	 */
	private static function join(array $parts)
	{
		foreach ($parts as $part) {
			if (!is_string($part) && !self::isRepeatable($part)) {
				return null;
			}
		}

		return count($parts) < 2 ? $parts[0] ?? null : new InterpolatedString(array_map(
			static fn ($part) => is_string($part) ? new InterpolatedStringPart($part) : $part,
			$parts,
		));
	}

	/**
	 * @return list<string|Expr>
	 */
	private static function parts(Expr $name): array
	{
		if ($name instanceof String_) {
			return [$name->value];
		}

		if ($name instanceof Concat) {
			return [...self::parts($name->left), ...self::parts($name->right)];
		}

		if (!$name instanceof InterpolatedString) {
			return [$name];
		}

		$parts = [];
		foreach ($name->parts as $part) {
			$parts = $part instanceof InterpolatedStringPart
				? [...$parts, $part->value]
				: [...$parts, ...self::parts($part)];
		}

		return $parts;
	}

	/** Whether the expression has the same value until the scope forgets what it is made of. */
	private static function isRepeatable(Expr $expr): bool
	{
		if ($expr instanceof Variable) {
			return is_string($expr->name);
		}

		if ($expr instanceof PropertyFetch) {
			return $expr->name instanceof Identifier && self::isRepeatable($expr->var);
		}

		if ($expr instanceof ArrayDimFetch) {
			return $expr->dim !== null && self::isRepeatable($expr->var) && self::isRepeatable($expr->dim);
		}

		return ($expr instanceof Scalar && !$expr instanceof InterpolatedString)
			|| $expr instanceof ConstFetch
			|| $expr instanceof ClassConstFetch;
	}

	/**
	 * Whether the scope has passed the component at the names.
	 *
	 * @param list<string|Expr> $segments
	 */
	private static function holds(
		Expr $receiver,
		array $segments,
		bool $byOffset,
		Scope $scope,
		?OverriddenReads $overridden
	): bool
	{
		$name = array_pop($segments);
		if ($name === null) {
			return false;
		}

		foreach ($segments as $segment) {
			$receiver = self::below($receiver, $segment);
		}

		// Past the first name of a joined one the containers are asked by getComponent().
		return $scope->hasExpressionType(self::read($receiver, $name, self::READ, $scope))->yes()
			&& (
				($byOffset && $segments === [])
				|| $scope->hasExpressionType(self::read($receiver, $name, self::HELD, $scope))->yes()
				|| ($overridden !== null && !$overridden->mayRunOverride(self::below($receiver, $name), $scope))
			);
	}

	/**
	 * The component as code reads it, the receiver of a read of what it holds.
	 *
	 * @param string|Expr $name
	 */
	private static function below(Expr $receiver, $name): Expr
	{
		return new ArrayDimFetch($receiver, is_string($name) ? new String_($name) : $name);
	}

	/**
	 * @param string|Expr $name
	 */
	private static function read(Expr $receiver, $name, string $mark, Scope $scope): PassedRead
	{
		$printer = $scope->toWalkScope()->getExprPrinter();

		return is_string($name)
			? new PassedRead($receiver, new String_($name), $mark, $printer->printExpr($receiver), $name)
			: new PassedRead($receiver, $name, $mark, $printer->printExpr($receiver), $printer->printExpr($name));
	}

}
