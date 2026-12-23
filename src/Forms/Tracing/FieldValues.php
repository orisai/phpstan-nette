<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Nette\Forms\Controls\UploadControl;
use Nette\Http\FileUpload;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Forms\Catalog\ChoiceItemKeyResolver;
use OriPhpstan\Nette\Forms\Catalog\ChoiceKeys;
use OriPhpstan\Nette\Forms\Catalog\ChoiceModel;
use OriPhpstan\Nette\Forms\Catalog\ControlAcceptedTypeResolver;
use OriPhpstan\Nette\Forms\Catalog\ControlValueResolution;
use OriPhpstan\Nette\Forms\Catalog\NetteEffectiveControlValueTypeResolver;
use OriPhpstan\Nette\Forms\Catalog\RuleCastType;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Accessory\AccessoryArrayListType;
use PHPStan\Type\Accessory\AccessoryNonEmptyStringType;
use PHPStan\Type\Accessory\AccessoryNumericStringType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\NeverType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeTraverser;
use PHPStan\Type\UnionType;
use Stringable;
use Throwable;
use function count;
use function in_array;
use function serialize;

/**
 * The value a control reads: the catalog's read type of its class or vendor factory, narrowed and widened by what its
 * record says the modelled calls did.
 */
final class FieldValues
{

	private const TEXT_SPECS = ['text', 'integer', 'float', 'hidden'];

	private ControlAnnotationValueTypeReader $catalog;

	private NetteEffectiveControlValueTypeResolver $resolver;

	private ChoiceItemKeyResolver $items;

	private ReflectionProvider $reflectionProvider;

	/** @var array<string, array{FieldRecord, ControlValueResolution}>|null */
	private ?array $memo = null;

	private int $resolved = 0;

	public function __construct(
		ControlAnnotationValueTypeReader $catalog,
		NetteEffectiveControlValueTypeResolver $resolver,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->catalog = $catalog;
		$this->resolver = $resolver;
		$this->reflectionProvider = $reflectionProvider;
		$this->items = new ChoiceItemKeyResolver($reflectionProvider);
	}

	/**
	 * Runs the callback with each resolution remembered by its record, which is immutable, so each is resolved once.
	 *
	 * @template T
	 * @param callable(): T $callback
	 * @return T
	 */
	public function remembering(callable $callback)
	{
		$outer = $this->memo;
		$this->memo ??= [];
		try {
			return $callback();
		} finally {
			$this->memo = $outer;
		}
	}

	/**
	 * How many resolutions were computed, remembered ones left out.
	 */
	public function resolved(): int
	{
		return $this->resolved;
	}

	public function resolution(string $class, ?FieldRecord $record): ControlValueResolution
	{
		if ($this->memo === null || $record === null) {
			return $this->resolve($class, $record);
		}

		try {
			$key = $class . "\0" . serialize($record);
		} catch (Throwable $e) {
			return $this->resolve($class, $record);
		}

		if (isset($this->memo[$key])) {
			return $this->memo[$key][1];
		}

		$resolution = $this->resolve($class, $record);
		$this->memo[$key] = [$record, $resolution];

		return $resolution;
	}

	private function resolve(string $class, ?FieldRecord $record): ControlValueResolution
	{
		$this->resolved++;
		$resolution = $this->initial($class, $record);
		if ($record === null) {
			return $resolution;
		}

		$controlClass = $resolution->getControlClass();
		$customNullable = false;
		$required = $record->getRequired() === Certainty::HAPPENS;
		foreach ($record->getCalls() as $method => $argument) {
			if ($controlClass === null) {
				break;
			}

			if ($this->catalog->isReadByArgModifier($controlClass, $method)) {
				$base = $this->catalog->readTypeByArg($controlClass, $method, $argument);
				if ($base !== null && $resolution->getKind() === ControlValueResolution::KIND_VALUE) {
					$resolution = $resolution->withValueType(TypeCombinator::union($base, new NullType()));
				}
			}

			$effect = $this->catalog->modifierEffectForMethod($controlClass, $method);
			$customNullable = $customNullable || $effect === ControlAnnotationValueTypeReader::MODIFIER_NULLABLE;
			$required = $required || $effect === ControlAnnotationValueTypeReader::MODIFIER_REQUIRED;
		}

		// A modifier called on some paths only widens the value by what it gives where it was called.
		foreach ($record->getSomeCalls() as $method => $arguments) {
			if ($controlClass === null) {
				break;
			}

			if ($this->catalog->isReadByArgModifier($controlClass, $method)) {
				foreach ($arguments as $argument) {
					$base = $this->catalog->readTypeByArg($controlClass, $method, $argument);
					if ($base !== null && $resolution->getKind() === ControlValueResolution::KIND_VALUE) {
						$resolution = $resolution->withValueType(
							TypeCombinator::union($resolution->getValueType() ?? $base, $base, new NullType()),
						);
					}
				}
			}

			$customNullable = $customNullable
				|| $this->catalog->modifierEffectForMethod($controlClass, $method)
					=== ControlAnnotationValueTypeReader::MODIFIER_NULLABLE;
		}

		if (!$record->isItemsUnknown()) {
			$resolution = $this->choice($resolution, $record);
		}

		$cast = null;
		$conditional = [];
		foreach ($record->getRules() as $rule => $isConditional) {
			$ruleCast = $this->catalog->ruleCastType($rule);
			if ($ruleCast === null) {
				continue;
			}

			if ($isConditional) {
				$conditional[] = TypeCombinator::removeNull($ruleCast->getReadType());
			} else {
				$cast = $ruleCast;
			}
		}

		if ($cast !== null) {
			$resolution = $this->cast($resolution, $cast);
		}

		$nullable = $record->getNullable() === Certainty::HAPPENS;
		$maybeNullable = in_array($record->getNullable(), [Certainty::MAYBE, Certainty::UNKNOWN], true);
		$appliesNullable = $customNullable
			|| ($nullable && in_array($resolution->getAcceptedSetSpec(), self::TEXT_SPECS, true));
		if ($appliesNullable) {
			$resolution = ControlValueResolution::applyNullable($resolution);
		} elseif ($cast !== null) {
			$resolution = $this->withValue($resolution, static fn (Type $value): Type => TypeCombinator::union(
				$value,
				new ConstantStringType(''),
			));
		}

		if ($conditional !== []) {
			$resolution = $this->withValue(
				$resolution,
				static fn (Type $value): Type => TypeCombinator::union($value, ...$conditional),
			);
		}

		if (
			$resolution->getKind() === ControlValueResolution::KIND_VALUE
			&& in_array($resolution->getAcceptedSetSpec(), ['integer', 'float'], true)
		) {
			$resolution = $resolution->withUnvalidatedExtra(new StringType());
		}

		if (
			!$appliesNullable
			&& $maybeNullable
			&& in_array($resolution->getAcceptedSetSpec(), self::TEXT_SPECS, true)
		) {
			$resolution = $this->withValue(
				$resolution,
				static fn (Type $value): Type => TypeCombinator::union($value, new NullType()),
			);
		}

		if ($resolution->getAcceptedSetSpec() === 'upload' && ($nullable || $maybeNullable)) {
			$resolution = $this->uploadNullable($resolution, $nullable);
		}

		if (
			$record->getUnchecked() !== Certainty::NEVER
			&& in_array($resolution->getAcceptedSetSpec(), ['choice', 'multichoice'], true)
		) {
			$resolution = $resolution->withAcceptedSetSpec(
				$resolution->getAcceptedSetSpec() . ControlAcceptedTypeResolver::UNCHECKED_SUFFIX,
			);
		}

		foreach ($record->getEnums() as $enum) {
			$resolution = $this->enum($resolution, $enum);
		}

		$written = $record->writtenType();
		if (
			($written !== null || $record->isWrittenUnknown())
			&& $resolution->getKind() === ControlValueResolution::KIND_VALUE
			&& in_array($resolution->getAcceptedSetSpec(), self::TEXT_SPECS, true)
		) {
			$written = $record->isWrittenUnknown() || $written === null
				? self::anyWritable()
				: TypeCombinator::removeNull($written);
			$value = $resolution->getValueType();
			if (
				$appliesNullable
				&& $value !== null
				&& TypeCombinator::removeNull($value)->isNonEmptyString()->yes()
			) {
				// The nullable control reads '' back as null (TextBase::getValue()), so a written string reads back non-empty.
				$written = TypeTraverser::map($written, static function (Type $type, callable $traverse): Type {
					if ($type instanceof UnionType) {
						return $traverse($type);
					}

					return $type->isString()->yes()
						? TypeCombinator::intersect($type, new AccessoryNonEmptyStringType())
						: $type;
				});
			}

			$extra = $resolution->getUnvalidatedExtra();
			$resolution = $resolution->withUnvalidatedExtra(
				$extra === null ? $written : TypeCombinator::union($extra, $written),
			);
		}

		$filtered = $record->filteredType();
		if (
			($filtered !== null || $record->isFilteredUnknown())
			&& in_array($resolution->getAcceptedSetSpec(), self::TEXT_SPECS, true)
		) {
			$result = $record->isFilteredUnknown() || $filtered === null
				? self::anyWritable()
				: TypeCombinator::removeNull($filtered);
			$resolution = $this->withValue(
				$resolution,
				static fn (Type $value): Type => TypeCombinator::union($value, $result),
			);
		}

		$omitted = $record->getOmitted();
		$disabled = $record->getDisabled();
		if ($omitted === Certainty::HAPPENS || ($omitted === null && $disabled === Certainty::HAPPENS)) {
			$resolution = $resolution->withOmitted();
		} elseif (
			$omitted === Certainty::UNKNOWN
			|| ($omitted === null && $disabled === Certainty::UNKNOWN)
		) {
			$resolution = $resolution->withOmissionUnknown();
		} elseif ($omitted === Certainty::MAYBE || ($omitted === null && $disabled === Certainty::MAYBE)) {
			$resolution = $resolution->withOmissionMaybe();
		}

		return $required ? $resolution->withRequired() : $resolution;
	}

	private function initial(string $class, ?FieldRecord $record): ControlValueResolution
	{
		$factories = $record === null ? [] : $record->getFactories();
		$factory = count($factories) === 1 ? $factories[0] : null;
		$vendorClass = $factory === null ? null : $this->catalog->controlClassForAddMethod($factory);
		$valueType = $vendorClass === null ? null : $this->catalog->readTypeForAddMethod($factory);
		if ($vendorClass !== null && $valueType !== null) {
			$resolution = new ControlValueResolution(
				ControlValueResolution::KIND_VALUE,
				$valueType,
				$vendorClass,
				false,
				$this->catalog->writeSpecForAddMethod($factory) ?? $this->resolver->resolveControlType(
					new ObjectType($vendorClass),
				)->getAcceptedSetSpec(),
			);

			return $resolution->withUnvalidatedExtra($this->uploadExtra($factory));
		}

		return $this->resolver->resolveControlType(new ObjectType($class));
	}

	private function uploadExtra(string $factory): ?Type
	{
		if ($factory !== 'addUpload' && $factory !== 'addMultiUpload') {
			return null;
		}

		if (!$this->reflectionProvider->getClass(UploadControl::class)->hasNativeMethod('setNullable')) {
			return new NullType();
		}

		return $factory === 'addMultiUpload' ? new ObjectType(FileUpload::class) : null;
	}

	private function choice(ControlValueResolution $resolution, FieldRecord $record): ControlValueResolution
	{
		$controlClass = $resolution->getControlClass();
		$model = $controlClass === null ? null : $this->catalog->choiceModelForClass($controlClass);
		if ($model === null || $resolution->getKind() !== ControlValueResolution::KIND_VALUE) {
			return $resolution;
		}

		$keys = [];
		foreach ($record->getItems() as [$items, $useKeys, $lexical, $typed]) {
			$known = $this->items->resolveKeyUnion(
				$items,
				$useKeys,
				$lexical !== '' && $this->reflectionProvider->hasClass($lexical)
					? $this->reflectionProvider->getClass($lexical)
					: null,
				ChoiceModel::groupsItems((string) $controlClass),
			) ?? ($typed === null ? null : ChoiceKeys::within($typed, $model->getKeyDomain()));
			if ($known === null) {
				$keys = [];

				break;
			}

			$keys[] = $known;
		}

		$known = $keys === [] ? null : TypeCombinator::union(...$keys);

		return $resolution->withValueType($model->getReadType($known instanceof NeverType ? null : $known));
	}

	private function cast(ControlValueResolution $resolution, RuleCastType $cast): ControlValueResolution
	{
		return $resolution->getKind() !== ControlValueResolution::KIND_VALUE
			? $resolution
			: $resolution->withValueType($cast->getReadType())->withAcceptedSetSpec($cast->getWriteSetSpec());
	}

	/**
	 * What a text control's setValue() keeps: any scalar or Stringable.
	 */
	private static function anyWritable(): Type
	{
		return TypeCombinator::union(
			new StringType(),
			new IntegerType(),
			new FloatType(),
			new BooleanType(),
			new ObjectType(Stringable::class),
		);
	}

	/**
	 * @param callable(Type): Type $change
	 */
	private function withValue(ControlValueResolution $resolution, callable $change): ControlValueResolution
	{
		$value = $resolution->getValueType();

		return $resolution->getKind() !== ControlValueResolution::KIND_VALUE || $value === null
			? $resolution
			: $resolution->withValueType($change($value));
	}

	private function uploadNullable(ControlValueResolution $resolution, bool $certain): ControlValueResolution
	{
		$value = $resolution->getValueType();
		if ($resolution->getKind() !== ControlValueResolution::KIND_VALUE || $value === null) {
			return $resolution; // @codeCoverageIgnore an upload spec is set only on a value resolution with a value type
		}

		if (!$value->isList()->yes()) {
			return $resolution->withValueType(TypeCombinator::union($value, new NullType()));
		}

		$extra = $resolution->getUnvalidatedExtra();

		return $resolution->withUnvalidatedExtra(
			$certain || $extra === null ? new NullType() : TypeCombinator::union($extra, new NullType()),
		);
	}

	private function enum(ControlValueResolution $resolution, string $enumClass): ControlValueResolution
	{
		$value = $resolution->getValueType();
		if (
			$resolution->getKind() !== ControlValueResolution::KIND_VALUE
			|| $value === null
			|| !$this->reflectionProvider->hasClass($enumClass)
			|| !$this->reflectionProvider->getClass($enumClass)->isBackedEnum()
		) {
			return $resolution;
		}

		$values = [];
		foreach ($this->reflectionProvider->getClass($enumClass)->getEnumCases() as $case) {
			$backing = $case->getBackingValueType();
			if ($backing === null) {
				return $resolution;
			}

			$values[] = $backing;
			if ($backing->isInteger()->yes()) {
				$values[] = TypeCombinator::intersect(new StringType(), new AccessoryNumericStringType());
			}
		}

		if ($values === []) {
			return $resolution;
		}

		$allowed = TypeCombinator::union(...$values);
		$element = $value->isList()->yes() ? $value->getIterableValueType() : TypeCombinator::removeNull($value);
		$met = TypeCombinator::intersect($element, $allowed);
		if ($met instanceof NeverType) {
			return $resolution;
		}

		if ($value->isList()->yes()) {
			$narrowed = TypeCombinator::intersect(
				new ArrayType(new IntegerType(), $met),
				new AccessoryArrayListType(),
			);
		} else {
			$parts = [$met];
			if (!$value->isNull()->no()) {
				$parts[] = new NullType();
			}

			if ($value->isSuperTypeOf(new ConstantStringType(''))->yes()) {
				$parts[] = new ConstantStringType('');
			}

			$narrowed = TypeCombinator::union(...$parts);
		}

		$extra = $resolution->getUnvalidatedExtra();

		return $resolution
			->withValueType($narrowed)
			->withUnvalidatedExtra($extra === null ? $value : TypeCombinator::union($extra, $value));
	}

}
