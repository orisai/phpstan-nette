<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog;

use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Cache\ExpressionDependencies;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function count;
use function get_class;

/**
 * Resolves, scope-free, a choice control's items argument (a literal array or a class constant) to the union of its
 * item keys, as PHP keys an array (a decimal string is an int).
 */
final class ChoiceItemKeyResolver
{

	private ?ReflectionProvider $reflectionProvider;

	private ?DependencyRecorder $recorder;

	public function __construct(?ReflectionProvider $reflectionProvider, ?DependencyRecorder $recorder = null)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->recorder = $recorder;
	}

	/**
	 * @param bool|null $groups whether an array among the items is a group, as in ChoiceKeys::ofItems()
	 * @return Type|null null when the items are not provably a closed, non-empty set of int/string literal keys
	 */
	public function resolveKeyUnion(
		Expr $items,
		bool $useKeys,
		?ClassReflection $classReflection,
		?bool $groups = null
	): ?Type
	{
		if ($items instanceof ClassConstFetch) {
			$type = $this->constType($items, $classReflection);

			return $type === null ? null : ChoiceKeys::ofItems($type, $useKeys, $groups);
		}

		$keys = $items instanceof Array_ ? $this->keysFromArrayNode($items, $useKeys) : null;

		return $keys === null || $keys === [] ? null : TypeCombinator::union(...$keys);
	}

	/** @return list<Type>|null */
	private function keysFromArrayNode(Array_ $node, bool $useKeys): ?array
	{
		$keys = [];
		$allExplicitKeys = true;
		$allImplicitKeys = true;

		foreach ($node->items as $item) {
			if ($item->unpack || $item->byRef) {
				return null;
			}

			if ($item->value instanceof Array_) {
				return null;
			}

			if (!$useKeys) {
				$valueLiteral = $this->scalarKeyFromNode($item->value);
				if ($valueLiteral === null) {
					return null;
				}

				$keys[] = $valueLiteral;

				continue;
			}

			if ($item->key === null) {
				$allExplicitKeys = false;

				continue;
			}

			$allImplicitKeys = false;
			$keyLiteral = $this->scalarKeyFromNode($item->key);
			if ($keyLiteral === null) {
				return null;
			}

			$keys[] = $keyLiteral;
		}

		if (!$useKeys) {
			return $keys;
		}

		if ($allImplicitKeys) {
			return $this->sequentialKeys(count($node->items));
		}

		if (!$allExplicitKeys) {
			return null;
		}

		return $keys;
	}

	/** @return list<ConstantIntegerType> */
	private function sequentialKeys(int $count): array
	{
		$keys = [];
		for ($i = 0; $i < $count; $i++) {
			$keys[] = new ConstantIntegerType($i);
		}

		return $keys;
	}

	private function scalarKeyFromNode(Expr $node): ?Type
	{
		if ($node instanceof String_) {
			return (new ConstantStringType($node->value))->toArrayKey();
		}

		// A class-name compare, not instanceof: PHPStan resolves Int_ against its own bundled parser typing.
		if (get_class($node) === Int_::class) {
			/** @var Int_ $node */
			return new ConstantIntegerType($node->value);
		}

		return null;
	}

	private function constType(ClassConstFetch $fetch, ?ClassReflection $classReflection): ?Type
	{
		if (
			$this->reflectionProvider === null
			|| !$fetch->name instanceof Identifier
			|| !$fetch->class instanceof Name
		) {
			return null;
		}

		$className = $fetch->class->toString();
		if ($className === 'self' || $className === 'static') {
			$target = $classReflection;
		} elseif ($this->reflectionProvider->hasClass($className)) {
			$target = $this->reflectionProvider->getClass($className);
		} else {
			if ($this->recorder !== null) {
				$this->recorder->recordAbsentClass($className);
			}

			$target = null;
		}

		if ($target === null || !$target->hasConstant($fetch->name->toString())) {
			return null;
		}

		$constant = $target->getConstant($fetch->name->toString());
		if ($this->recorder !== null) {
			(new ExpressionDependencies($this->reflectionProvider, $this->recorder))->recordConstant($constant);
		}

		return $constant->getValueType();
	}

}
