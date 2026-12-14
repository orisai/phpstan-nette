<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Type;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use PHPStan\TrinaryLogic;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ErrorType;
use PHPStan\Type\IsSuperTypeOfResult;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeTraverser;
use PHPStan\Type\VerbosityLevel;
use function array_map;
use function count;
use function sha1;

final class FormShapeType extends ObjectType
{

	private FormShape $shape;

	private bool $validated;

	private bool $positional;

	private ?string $cacheDescription = null;

	public function __construct(string $className, FormShape $shape, bool $validated = false, bool $positional = false)
	{
		$this->shape = $shape;
		$this->validated = $validated;
		$this->positional = $positional;
		parent::__construct($className);
	}

	// The shape is the form where one expression of a body is read (a local, a call's result, a child of either): a copy
	// PHPStan keeps elsewhere goes stale when the object changes through another name.
	public function isPositional(): bool
	{
		return $this->positional;
	}

	// The type with every form shape it holds read at one point of a body.
	public static function positioned(Type $type): Type
	{
		return TypeTraverser::map($type, static function (Type $type, callable $traverse): Type {
			if ($type instanceof self) {
				return $type->positional
					? $type
					: new self($type->getClassName(), $type->shape, $type->validated, true);
			}

			if ($type instanceof FormReplicatorType) {
				return $type->withPositional();
			}

			return $traverse($type);
		});
	}

	// The type with every form shape read at one point of a body replaced by the form's class.
	public static function unpositioned(Type $type): Type
	{
		return TypeTraverser::map($type, static function (Type $type, callable $traverse): Type {
			if (
				(
					$type instanceof self
					&& $type->positional
				)
				|| (
					$type instanceof FormReplicatorType
					&& $type->isPositional()
				)
			) {
				return new ObjectType($type->getClassName());
			}

			return $type instanceof self || $type instanceof FormReplicatorType ? $type : $traverse($type);
		});
	}

	public static function isPositionalIn(Type $type): bool
	{
		$positional = false;
		TypeTraverser::map($type, static function (Type $type, callable $traverse) use (&$positional): Type {
			if (
				(
					$type instanceof self
					&& $type->positional
				)
				|| (
					$type instanceof FormReplicatorType
					&& $type->isPositional()
				)
			) {
				$positional = true;

				return $type;
			}

			return $type instanceof self || $type instanceof FormReplicatorType ? $type : $traverse($type);
		});

		return $positional;
	}

	public function getFormShape(): FormShape
	{
		return $this->shape;
	}

	/**
	 * True once the form has passed validation (inside an `if ($form->isValid())`
	 * branch), so getValues() projects the post-validation (filled) shape.
	 */
	public function isValidated(): bool
	{
		return $this->validated;
	}

	/**
	 * Yes for a name the shape can prove DEFINITELY exists - a slot or nested container/replicator
	 * whose presence is Certainty::HAPPENS on every path - with separator descent for a path name
	 * (`'a-b'`), through the shared ShapePath walk that owns Nette's own
	 * Container::getComponent() semantics. This is the one consumer that walks with
	 * $requireDefinitePresence on: core's issetCheck() takes a Yes literally, so a hop through a
	 * container that might not be attached must not produce one. Everything else delegates to
	 * parent::, which is Maybe for a string offset (the wrapped Container's ArrayAccess<string,
	 * IComponent> stub) - NEVER No: FormShapeUnknownAccessRule stays the sole authority on reporting
	 * absence, and a No here would double-report against it.
	 *
	 * A componentTypes-only entry (a value-less control like a submit button) contributes Yes on the
	 * same terms as the other three and on no easier ones: only when its own presence axis says
	 * HAPPENS. That axis is what FormShape::joinBranch() MEETS; before it existed the map was accumulated with a bare union, so a name any one branch
	 * added looked exactly like a name every branch added, and answering Yes off the mere existence
	 * of an entry mis-resolved `if ($c) { $form->addSubmit('save', ...); } $form['save'] ?? null;` to
	 * non-nullable - core's MutatingScope::issetCheck() takes this method's Yes branch literally.
	 * That case still answers Maybe; what changed is that the unconditional one no longer has to.
	 *
	 * classify() (FormShapeUnknownAccessRule) still treats the mere EXISTENCE of a componentTypes
	 * entry as sufficient for NOT reporting an absence, and deliberately does not consult the presence
	 * axis: a false negative there only means stay silent, the safe direction, while a false Yes here
	 * misinforms core about nullability with nothing behind it since the |null was removed as
	 * redundancy.
	 */
	public function hasOffsetValueType(Type $offsetType): TrinaryLogic
	{
		$names = ComponentPath::offsetNames($offsetType);
		if (count($names) === 1 && ShapePath::hasDefinitePath($this->shape, ComponentPath::split($names[0]))) {
			return TrinaryLogic::createYes();
		}

		return parent::hasOffsetValueType(self::nameOffset($offsetType));
	}

	public function getOffsetValueType(Type $offsetType): Type
	{
		// PHPStan 2.3 types the value of `$form['x'] ?? …` and isset() from this method instead of the
		// offsetGet() dynamic return type extensions, and keeps that answer for later reads of the
		// same offset. ErrorType and mixed stay with the offsetGet() channel and the parent.
		$names = ComponentPath::offsetNames($offsetType);
		if (count($names) === 1) {
			$type = FormShapeProjector::offsetPath($this->shape, ComponentPath::split($names[0]));
			if ($type !== null && !$type instanceof ErrorType && !$type instanceof MixedType) {
				return $type;
			}
		}

		return parent::getOffsetValueType(self::nameOffset($offsetType));
	}

	public function setOffsetValueType(?Type $offsetType, Type $valueType, bool $unionValues = true): Type
	{
		return parent::setOffsetValueType(
			$offsetType === null ? null : self::nameOffset($offsetType),
			$valueType,
			$unionValues,
		);
	}

	/**
	 * The offset as the name Nette's ArrayAccess reads, an int one as its decimal string, which phpstan-nette's stub
	 * of the container does not declare.
	 */
	private static function nameOffset(Type $offsetType): Type
	{
		if (!$offsetType->isInteger()->yes()) {
			return $offsetType;
		}

		$names = ComponentPath::offsetNames($offsetType);

		return $names === []
			? new StringType()
			: TypeCombinator::union(
				...array_map(static fn (string $name): Type => new ConstantStringType($name), $names),
			);
	}

	// A form proven validated is a narrower form: a join with one not proven so keeps the latter. Two shapes of one class
	// are two objects: a join keeps both (the containers getComponents() yields).
	public function isSuperTypeOf(Type $type): IsSuperTypeOfResult
	{
		$result = parent::isSuperTypeOf($type);
		if (!$result->yes()) {
			return $result;
		}

		return ($this->validated && !($type instanceof self && $type->validated))
			|| ($type instanceof self && !$this->sameShape($type))
			? IsSuperTypeOfResult::createMaybe()
			: $result;
	}

	private function sameShape(self $type): bool
	{
		return $this->shape === $type->shape
			|| $this->shape->describe(VerbosityLevel::cache(), true) === $type->shape->describe(
				VerbosityLevel::cache(),
				true,
			);
	}

	public function equals(Type $type): bool
	{
		if (!$type instanceof self) {
			return false;
		}

		return $this->validated === $type->validated
			&& $this->positional === $type->positional
			&& parent::equals($type)
			&& $this->describe(VerbosityLevel::cache()) === $type->describe(VerbosityLevel::cache());
	}

	// PHPStan keys its isSuperTypeOf() and union caches by the cache description, so it carries the class, the shape
	// and the validation; the other levels stay the class and the shape users read.
	public function describe(VerbosityLevel $level): string
	{
		if ($level->isCache()) {
			return $this->cacheDescription ??= parent::describe($level) . '{' . sha1(
				$this->shape->describe(VerbosityLevel::cache(), true),
			) . ($this->validated ? ',validated' : '') . ($this->positional ? ',positional' : '') . '}';
		}

		if ($level->isPrecise()) {
			return $this->getClassName() . $this->shape->describe($level, true);
		}

		return $this->getClassName();
	}

}
