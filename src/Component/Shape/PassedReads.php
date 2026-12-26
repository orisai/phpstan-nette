<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Shape;

use Nette\ComponentModel\IComponent;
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
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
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

	private const MARK = "\0passed\0";

	private function __construct()
	{
	}

	/**
	 * The scope after a read that throws for a missing child, with every component the name leads through.
	 */
	public static function pass(Expr $receiver, Expr $nameExpr, MutatingScope $scope): MutatingScope
	{
		$type = new ObjectType(IComponent::class);
		$segments = self::segments($nameExpr, $scope);
		foreach ($segments as $index => $segment) {
			$holder = self::at($receiver, array_slice($segments, 0, $index));
			$holderType = $scope->getType($holder);
			// The scope would take the key for an offset of the array.
			if (!$holderType instanceof MixedType && !$holderType->isArray()->no()) {
				break;
			}

			$scope = $scope->specifyExpressionType(
				self::key($holder, $segment),
				$type,
				$type,
				TrinaryLogic::createYes(),
			);
		}

		return $scope;
	}

	/** Whether every path to the scope passed a read of the child. */
	public static function isPassed(Expr $receiver, Expr $nameExpr, Scope $scope): bool
	{
		$segments = self::segments($nameExpr, $scope);

		return $segments !== [] && self::holds($receiver, $segments, $scope);
	}

	/**
	 * @return int how many of the components the name leads through are passed, counted from the receiver
	 */
	public static function depth(Expr $receiver, Expr $nameExpr, Scope $scope): int
	{
		$segments = self::segments($nameExpr, $scope);
		for ($depth = count($segments); $depth > 0; $depth--) {
			if (self::holds($receiver, array_slice($segments, 0, $depth), $scope)) {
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
	private static function holds(Expr $receiver, array $segments, Scope $scope): bool
	{
		$name = array_pop($segments);

		return $name !== null
			&& $scope->hasExpressionType(self::key(self::at($receiver, $segments), $name))->yes();
	}

	/**
	 * @param list<string|Expr> $segments
	 */
	private static function at(Expr $receiver, array $segments): Expr
	{
		foreach ($segments as $segment) {
			$receiver = new ArrayDimFetch($receiver, is_string($segment) ? new String_($segment) : $segment);
		}

		return $receiver;
	}

	/**
	 * An offset no code reads, so that the scope forgets it with the receiver and nothing else asks for it.
	 *
	 * @param string|Expr $name
	 */
	private static function key(Expr $receiver, $name): Expr
	{
		return new ArrayDimFetch($receiver, is_string($name)
			? new String_(self::MARK . $name)
			: new Concat(new String_(self::MARK), $name));
	}

}
