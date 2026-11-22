<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Analyzer;

use OriPhpstan\Nette\Forms\Shape\FormShape;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Type\BooleanType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Stringable;
use function in_array;
use function spl_object_id;

// The values a builder writes with `$form->setDefaults([…])` or `setValues([…])`: a text control keeps a written value
// as it is until a submission replaces it, so each control the literal array names reads it back outside a validated
// context.
final class WrittenValues
{

	private const TEXT_SPECS = ['text', 'integer', 'float', 'hidden'];

	/**
	 * @param array<Node\Stmt> $stmts
	 */
	public static function apply(FormShape $shape, array $stmts, string $varName, Scope $scope): FormShape
	{
		$finder = new NodeFinder();
		$nested = [];
		foreach ($finder->find(
			$stmts,
			static fn (Node $node): bool => $node instanceof Closure || $node instanceof ArrowFunction,
		) as $function) {
			foreach ($finder->findInstanceOf([$function], MethodCall::class) as $inner) {
				$nested[spl_object_id($inner)] = true;
			}
		}

		foreach ($finder->findInstanceOf($stmts, MethodCall::class) as $call) {
			$values = $call->getRawArgs()[0] ?? null;
			if (
				isset($nested[spl_object_id($call)])
				|| !$call->var instanceof Variable
				|| $call->var->name !== $varName
				|| !$call->name instanceof Identifier
				|| !in_array($call->name->toLowerString(), ['setdefaults', 'setvalues'], true)
				|| !$values instanceof Node\Arg
			) {
				continue;
			}

			$shape = $values->value instanceof Array_
				? self::written($shape, $values->value, $scope)
				: self::writtenType($shape, self::followed($values->value) ? $scope->getType($values->value) : null);
		}

		return $shape;
	}

	// A value whose type the scope of the builder's start gives: one reading no local variable.
	public static function followed(Expr $value): bool
	{
		return (new NodeFinder())->findFirst(
			$value,
			static fn (Node $node): bool => $node instanceof Variable && $node->name !== 'this',
		) === null;
	}

	private static function written(FormShape $shape, Array_ $values, Scope $scope): FormShape
	{
		$slots = $shape->getSlots();
		$containers = $shape->getContainers();
		foreach ($values->items as $item) {
			if (!$item->key instanceof Scalar\String_) {
				continue;
			}

			$name = $item->key->value;
			if (isset($containers[$name]) && $item->value instanceof Array_) {
				$containers[$name] = self::written($containers[$name], $item->value, $scope);

				continue;
			}

			$slot = $slots[$name] ?? null;
			if ($slot === null || !in_array($slot->getAcceptedSetSpec(), self::TEXT_SPECS, true)) {
				continue;
			}

			$slots[$name] = $slot->withUnvalidatedValue(
				TypeCombinator::removeNull(self::valueType($item->value, $scope)),
			);
		}

		return $shape->withSlotsAndContainers($slots, $containers);
	}

	// Values given as a typed value: a shape writes the controls its keys name, anything else every control.
	private static function writtenType(FormShape $shape, ?Type $values): FormShape
	{
		$slots = $shape->getSlots();
		$containers = $shape->getContainers();
		$arrays = $values !== null ? $values->getConstantArrays() : [];
		foreach ($slots as $name => $slot) {
			if (!in_array($slot->getAcceptedSetSpec(), self::TEXT_SPECS, true)) {
				continue;
			}

			$written = null;
			if ($arrays !== []) {
				foreach ($arrays as $array) {
					$value = $array->hasOffsetValueType(new ConstantStringType($name))->no()
						? null
						: $array->getOffsetValueType(new ConstantStringType($name));
					$written = $value === null
						? $written
						: ($written === null ? $value : TypeCombinator::union(
							$written,
							$value,
						));
				}
			} else {
				$written = $values !== null && $values->isIterable()->yes() && !self::unknown(
					$values->getIterableValueType(),
				)
					? $values->getIterableValueType()
					: self::accepted();
			}

			if ($written !== null) {
				$slots[$name] = $slot->withUnvalidatedValue(TypeCombinator::removeNull($written));
			}
		}

		foreach ($containers as $name => $child) {
			$containers[$name] = self::writtenType(
				$child,
				$arrays !== [] || $values === null ? null : $values->getIterableValueType(),
			);
		}

		return $shape->withSlotsAndContainers($slots, $containers);
	}

	private static function unknown(Type $type): bool
	{
		return $type instanceof MixedType;
	}

	// A literal is typed as written, a value the builder's start types by that type; any other value as what a text
	// control accepts.
	private static function valueType(Expr $value, Scope $scope): Type
	{
		if (self::followed($value)) {
			$type = $scope->getType($value);
			if (!self::unknown($type)) {
				return $type;
			}
		}

		return self::accepted();
	}

	private static function accepted(): Type
	{
		return TypeCombinator::union(
			new StringType(),
			new IntegerType(),
			new FloatType(),
			new BooleanType(),
			new ObjectType(Stringable::class),
		);
	}

}
