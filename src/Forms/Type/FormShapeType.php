<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Type;

use Nette\Forms\Container;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Cache\TypeCanonicalizer;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Support\HandedType;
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
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;
use function array_map;
use function count;
use function sha1;

final class FormShapeType extends ObjectType implements HandedType
{

	private FormShape $shape;

	private bool $validated;

	private bool $positional;

	private ?string $renderer = null;

	private ?string $expression = null;

	private bool $spelled = false;

	private ?string $cacheDescription = null;

	public function __construct(string $className, FormShape $shape, bool $validated = false, bool $positional = false)
	{
		$this->shape = $shape;
		$this->validated = $validated;
		$this->positional = $positional;
		parent::__construct($className);
	}

	/**
	 * The shape is the form where one expression of a body is read (a local, a call's result, a child of either): a copy
	 * PHPStan keeps elsewhere goes stale when the object changes through another name.
	 */
	public function isPositional(): bool
	{
		return $this->positional;
	}

	/**
	 * The type with every form shape it holds read at one point of a body.
	 */
	public static function positioned(Type $type): Type
	{
		return TypeTraverser::map($type, static function (Type $type, callable $traverse): Type {
			if ($type instanceof self) {
				return $type->positional
					? $type
					: $type->atOnePoint();
			}

			if ($type instanceof FormReplicatorType) {
				return $type->withPositional();
			}

			return $traverse($type);
		});
	}

	private function atOnePoint(): self
	{
		$form = $this->with($this->getClassName(), $this->shape, $this->validated);
		$form->positional = true;

		return $form;
	}

	/**
	 * The type with every form shape read at one point of a body replaced by the form's class.
	 */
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
	 * The shape with types that can be serialized.
	 */
	public function canonicalShape(): FormShape
	{
		return TypeCanonicalizer::canonicalizeShape($this->shape);
	}

	/**
	 * The shape of a value that is one of several forms, each known: what every one has is certain in it.
	 *
	 * @return FormShape|null null where the value may be anything else
	 */
	public static function joinedShape(Type $type): ?FormShape
	{
		$joined = null;
		foreach ($type instanceof UnionType ? $type->getTypes() : [$type] as $form) {
			if (!$form instanceof self) {
				return null;
			}

			$joined = $joined === null ? $form->shape : $joined->joinBranch($form->shape);
		}

		return $joined;
	}

	/**
	 * The class that handed the form to the template reading it, null for a form no renderer handed.
	 */
	public function getRenderer(): ?string
	{
		return $this->renderer;
	}

	/**
	 * The code handing the form over, null for a form no renderer handed.
	 */
	public function getExpression(): ?string
	{
		return $this->expression;
	}

	public function writtenAs(string $expression): self
	{
		$form = $this->with($this->getClassName(), $this->shape, $this->validated);
		$form->expression = $expression;

		return $form;
	}

	public function ofRenderer(string $renderer): self
	{
		$form = $this->with($this->getClassName(), $this->shape, $this->validated);
		$form->renderer = $renderer;

		return $form;
	}

	/**
	 * The form as another class or shape, handed by the same renderer.
	 */
	public function with(string $className, FormShape $shape, bool $validated): self
	{
		$form = new self($className, $shape, $validated, $this->positional);
		$form->renderer = $this->renderer;
		$form->expression = $this->expression;

		return $form;
	}

	public function spelled(): Type
	{
		if ($this->positional) {
			return new ObjectType($this->getClassName());
		}

		$form = $this->with($this->getClassName(), $this->shape, $this->validated);
		$form->spelled = true;

		return $form;
	}

	public function replaceable(): Type
	{
		return $this->with(
			$this->getClassName(),
			$this->shape->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN),
			$this->validated,
		);
	}

	public function unknown(Type $other): Type
	{
		$classes = $other->getObjectClassNames();

		return count($classes) === 1 && (new ObjectType(Container::class))->isSuperTypeOf($other)->yes()
			? new self(
				$classes[0],
				FormShape::empty($classes[0])->withUnknownReason(UnknownReason::UNRESOLVED_ORIGIN),
			)
			: $other;
	}

	public function declaredAs(string $class): Type
	{
		return $this->with($class, $this->shape, $this->validated);
	}

	/**
	 * Yes for a name or path the shape proves definitely exists (every hop with HAPPENS presence), the parent's answer
	 * otherwise, never No.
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

	/**
	 * A form proven validated is a narrower form: a join with one not proven so keeps the latter. Two shapes of one class
	 * are two objects: a join keeps both (the containers getComponents() yields), as it keeps those of two renderers.
	 */
	public function isSuperTypeOf(Type $type): IsSuperTypeOfResult
	{
		$result = parent::isSuperTypeOf($type);
		if (!$result->yes()) {
			return $result;
		}

		return ($this->validated && !($type instanceof self && $type->validated))
			|| ($type instanceof self && (
				$this->renderer !== $type->renderer
				|| $this->expression !== $type->expression
				|| !$this->sameShape($type)
			))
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
			&& $this->renderer === $type->renderer
			&& $this->expression === $type->expression
			&& parent::equals($type)
			&& $this->describe(VerbosityLevel::cache()) === $type->describe(VerbosityLevel::cache());
	}

	/**
	 * The cache description carries the class, the shape and the validation (PHPStan keys its isSuperTypeOf() and union
	 * caches by it); the other levels the class and the shape users read.
	 */
	public function describe(VerbosityLevel $level): string
	{
		if ($level->isCache()) {
			return $this->cacheDescription ??= parent::describe($level) . '{' . sha1(
				$this->shape->describe(VerbosityLevel::cache(), true),
			) . ($this->validated ? ',validated' : '') . ($this->positional ? ',positional' : '')
				. ($this->renderer !== null ? ',' . $this->renderer : '')
				. ($this->expression !== null ? ',' . $this->expression : '') . '}';
		}

		if ($level->isPrecise()) {
			if ($this->spelled) {
				return HandedForm::write($this);
			}

			return $this->getClassName() . $this->shape->describe($level, true);
		}

		return $this->getClassName();
	}

}
