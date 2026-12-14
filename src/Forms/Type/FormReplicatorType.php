<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Type;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use PHPStan\TrinaryLogic;
use PHPStan\Type\ErrorType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;
use function array_slice;
use function count;
use function sha1;

final class FormReplicatorType extends ObjectType
{

	private FormShapeType $innerRow;

	private FormShape $innerRowShape;

	private FormShape $own;

	private bool $positional;

	private ?string $cacheDescription = null;

	public function __construct(
		string $replicatorClass,
		string $innerRowClass,
		FormShape $innerRowShape,
		FormShape $ownShape,
		bool $positional = false
	)
	{
		$this->innerRow = new FormShapeType($innerRowClass, $innerRowShape);
		$this->innerRowShape = $innerRowShape;
		$this->own = $ownShape;
		$this->positional = $positional;
		parent::__construct($replicatorClass);
	}

	/**
	 * Its own children are the replicator where one expression of a body is read (FormShapeType::isPositional()).
	 */
	public function isPositional(): bool
	{
		return $this->positional;
	}

	public function withPositional(): self
	{
		return $this->positional
			? $this
			: new self($this->getClassName(), $this->innerRow->getClassName(), $this->innerRowShape, $this->own, true);
	}

	/**
	 * The children added straight onto the replicator container itself (`$rows->addSubmit('addNode', …)` on the
	 * addDynamic() return value), unlike the row shape.
	 */
	public function getOwnFormShape(): FormShape
	{
		return $this->own;
	}

	public function getRowType(): FormShapeType
	{
		return $this->innerRow;
	}

	public function withClass(string $replicatorClass): self
	{
		return new self(
			$replicatorClass,
			$this->innerRow->getClassName(),
			$this->innerRowShape,
			$this->own,
			$this->positional,
		);
	}

	public function isOffsetAccessible(): TrinaryLogic
	{
		return TrinaryLogic::createYes();
	}

	public function isOffsetAccessLegal(): TrinaryLogic
	{
		return TrinaryLogic::createYes();
	}

	public function getOffsetValueType(Type $offsetType): Type
	{
		// A constant string matching an own child (an "addNode" button) resolves to that child's type, not to the row.
		$strings = $offsetType->getConstantStrings();
		if (count($strings) === 1) {
			$ownType = $this->pathType(ComponentPath::split($strings[0]->getValue()));
			if ($ownType !== null) {
				return $ownType;
			}
		}

		// An offset with no constant value names a row wherever it may name a component (int|string).
		if (
			$strings === []
			&& (
				ShapePath::isRowKeyType($offsetType)->yes()
				|| (new UnionType([new IntegerType(), new StringType()]))->isSuperTypeOf($offsetType)->yes()
			)
		) {
			return $this->innerRow;
		}

		// Unresolvable: the wrapped class's own answer (IComponent), never the row shape, never ErrorType.
		return parent::getOffsetValueType($offsetType);
	}

	public function hasOffsetValueType(Type $offsetType): TrinaryLogic
	{
		// An integer offset is an on-demand row, a constant path the walk proves definite is Yes too; anything else is
		// the wrapped class's answer, never No: FormShapeUnknownAccessRule alone reports absence.
		$strings = $offsetType->getConstantStrings();
		$isChild = count($strings) === 1
			&& ShapePath::replicatorHasDefinitePath(
				$this->innerRowShape,
				$this->own,
				ComponentPath::split($strings[0]->getValue()),
			);

		// isRowKeyType() is not applied: core reads this answer of an object receiver only for a No.
		return $offsetType->isInteger()
			->or(TrinaryLogic::createFromBoolean($isChild))
			->or(parent::hasOffsetValueType($offsetType));
	}

	/**
	 * The type behind a component path that has already reached this replicator (`$rep['0-field']`,
	 * `$form['rows-0-field']`): a row for a certain row segment, a path into the own shape otherwise.
	 *
	 * @param non-empty-list<string> $segments
	 * @return Type|null null where unresolvable, a name a closed shape proves absent included
	 */
	public function pathType(array $segments): ?Type
	{
		if (ShapePath::isCertainRowSegment($this->own, $segments[0])) {
			$belowRow = array_slice($segments, 1);
			if ($belowRow === []) {
				return $this->innerRow;
			}

			return self::usable(FormShapeProjector::offsetPath($this->innerRowShape, $belowRow));
		}

		$walk = ShapePath::walk($this->own, $segments);
		if ($walk->getReplicatorHop() !== null) {
			return self::usable(FormShapeProjector::offsetPath($this->own, $segments));
		}

		if (!$walk->isLeaf()) {
			return null;
		}

		return FormShapeProjector::childType($walk->getShape(), $walk->getSegment());
	}

	private static function usable(?Type $type): ?Type
	{
		return $type === null || $type instanceof ErrorType ? null : $type;
	}

	public function equals(Type $type): bool
	{
		return $type instanceof self
			&& $this->positional === $type->positional
			&& parent::equals($type)
			&& $this->innerRow->describe(VerbosityLevel::cache()) === $type->innerRow->describe(VerbosityLevel::cache())
			&& $this->own->describe(VerbosityLevel::cache()) === $type->own->describe(VerbosityLevel::cache());
	}

	/**
	 * The cache description carries the replicator's class, its row and its own children (FormShapeType::describe()).
	 */
	public function describe(VerbosityLevel $level): string
	{
		if ($level->isCache()) {
			return $this->cacheDescription ??= parent::describe($level) . '<' . $this->innerRow->describe($level) . ', '
				. sha1(
					$this->own->describe(VerbosityLevel::cache(), true),
				) . ($this->positional ? ',positional' : '') . '>';
		}

		return 'array<int|string, ' . $this->innerRow->describe($level) . '>';
	}

}
