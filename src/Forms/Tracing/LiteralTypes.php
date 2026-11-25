<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use OriPhpstan\Nette\Tracing\Compose\Frame;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantBooleanType;
use PHPStan\Type\Constant\ConstantFloatType;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\NullType;
use PHPStan\Type\Type;
use function count;
use function in_array;
use function strtolower;

/**
 * The type of an argument written as a literal - a scalar, `true`, `false`, `null`, a class constant, an array of
 * them - without a scope, as the trace has none; null for anything else, which a reader takes as unknown.
 */
final class LiteralTypes
{

	private ReflectionProvider $reflectionProvider;

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->reflectionProvider = $reflectionProvider;
	}

	public function of(Expr $expr, Frame $frame): ?Type
	{
		if ($expr instanceof String_) {
			return new ConstantStringType($expr->value);
		}

		if ($expr instanceof Int_) {
			return new ConstantIntegerType($expr->value);
		}

		if ($expr instanceof Float_) {
			return new ConstantFloatType($expr->value);
		}

		if ($expr instanceof UnaryMinus && ($expr->expr instanceof Int_ || $expr->expr instanceof Float_)) {
			return $expr->expr instanceof Int_
				? new ConstantIntegerType(-$expr->expr->value)
				: new ConstantFloatType(-$expr->expr->value);
		}

		if ($expr instanceof ConstFetch) {
			$name = strtolower($expr->name->toString());
			if ($name === 'true' || $name === 'false') {
				return new ConstantBooleanType($name === 'true');
			}

			return $name === 'null' ? new NullType() : null;
		}

		if ($expr instanceof ClassConstFetch && $expr->class instanceof Name && $expr->name instanceof Identifier) {
			$class = strtolower($expr->class->toString());
			if ($expr->name->toLowerString() === 'class') {
				$reflection = $this->classOf($expr->class, $frame);

				return $reflection === null ? null : new ConstantStringType($reflection, true);
			}

			$owner = in_array($class, ['self', 'static'], true)
				? $frame->getLexicalClass()
				: ($this->reflectionProvider->hasClass($expr->class->toString())
					? $this->reflectionProvider->getClass($expr->class->toString())
					: null);
			if ($owner === null || !$owner->hasConstant($expr->name->toString())) {
				return null;
			}

			return $owner->getConstant($expr->name->toString())->getValueType();
		}

		if ($expr instanceof Array_) {
			$builder = ConstantArrayTypeBuilder::createEmpty();
			foreach ($expr->items as $item) {
				if ($item->byRef || $item->unpack) {
					return null;
				}

				$value = $this->of($item->value, $frame);
				$key = $item->key === null ? null : $this->of($item->key, $frame);
				if ($value === null || ($item->key !== null && $key === null)) {
					return null;
				}

				$builder->setOffsetValueType($key, $value);
			}

			return $builder->getArray();
		}

		return null;
	}

	// The literal string an argument is, null for any other.
	public function stringOf(Expr $expr, Frame $frame): ?string
	{
		$type = $this->of($expr, $frame);
		$strings = $type === null ? [] : $type->getConstantStrings();

		return count($strings) === 1 ? $strings[0]->getValue() : null;
	}

	private function classOf(Name $name, Frame $frame): ?string
	{
		$lower = strtolower($name->toString());
		if ($lower === 'self') {
			return $frame->getLexicalClass()->getName();
		}

		if ($lower === 'static') {
			return $frame->getEntryClass()->getName();
		}

		return $this->reflectionProvider->hasClass($name->toString())
			? $this->reflectionProvider->getClass($name->toString())->getName()
			: null;
	}

}
