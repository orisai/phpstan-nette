<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog;

use BackedEnum;
use DateTimeInterface;
use Nette\Forms\Controls\BaseControl;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\BooleanType;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\IterableType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Stringable;
use function in_array;
use function strlen;
use function strpos;
use function substr;

final class ControlAcceptedTypeResolver
{

	public const UNCHECKED_SUFFIX = '-unchecked';

	public const UNCHECKED_CHOICE = 'choice-unchecked';

	public const UNCHECKED_MULTICHOICE = 'multichoice-unchecked';

	private const CHOICE_KINDS = ['choice', 'multichoice', self::UNCHECKED_CHOICE, self::UNCHECKED_MULTICHOICE];

	private const OTHER_KINDS = ['text', 'integer', 'float', 'checkbox', 'hidden', 'upload', 'datetime', 'color'];

	private bool $scalarChoice;

	private ?TypeStringResolver $typeStringResolver;

	public function __construct(bool $scalarChoice, ?TypeStringResolver $typeStringResolver = null)
	{
		$this->scalarChoice = $scalarChoice;
		$this->typeStringResolver = $typeStringResolver;
	}

	/**
	 * Whether `ChoiceControl::setValue()` takes a scalar or Stringable and compares its string form with the item keys
	 * (nette/forms 3.3.2 and later, recognised by `setFixedValue()`).
	 */
	public static function scalarChoice(ReflectionProvider $reflectionProvider): bool
	{
		return $reflectionProvider->getClass(BaseControl::class)->hasNativeMethod('setFixedValue');
	}

	/**
	 * Whether the spec is a built-in kind, or `type`, `choice` or `multichoice` with a write type after a colon.
	 */
	public static function isSpec(string $spec): bool
	{
		$kind = self::kind($spec);
		$isChoice = in_array($kind, self::CHOICE_KINDS, true);

		return $kind === $spec
			? $isChoice || in_array($kind, self::OTHER_KINDS, true)
			: $isChoice || $kind === 'type';
	}

	public function isNoOp(string $spec): bool
	{
		return $spec === 'upload';
	}

	public function acceptedLabel(string $spec): string
	{
		$spec = self::checked($spec);
		$custom = $this->customType($spec);
		if ($custom !== null) {
			return $custom;
		}

		switch ($spec) {
			case 'text':
			case 'integer':
			case 'float':
				return 'scalar|Stringable|null';
			case 'checkbox':
				return 'scalar|null';
			case 'choice':
				return $this->scalarChoice ? 'scalar|Stringable|BackedEnum|null' : 'string|int|BackedEnum|null';
			case 'multichoice':
				return 'iterable<scalar|Stringable|BackedEnum>|scalar|null';
			case 'hidden':
				return 'scalar|Stringable|BackedEnum|null';
			case 'datetime':
				return 'DateTimeInterface|string|int|null';
			case 'color':
				return 'string|null';
			default:
				return 'mixed';
		}
	}

	/**
	 * Maps an unchecked choice spec (`checkDefaultValue(false)`) to the checked one, which accepts the same values.
	 */
	public static function checked(string $spec): string
	{
		return $spec === self::UNCHECKED_CHOICE || $spec === self::UNCHECKED_MULTICHOICE
			? substr(
				$spec,
				0,
				-strlen(self::UNCHECKED_SUFFIX),
			)
			: $spec;
	}

	public function accepted(string $spec, bool $nullable): Type
	{
		$spec = self::checked($spec);
		$custom = $this->customType($spec);
		if ($custom !== null) {
			return $this->typeStringResolver !== null
				? $this->typeStringResolver->resolve($custom)
				: new MixedType();
		}

		switch ($spec) {
			case 'text':
			case 'integer':
			case 'float':
				return TypeCombinator::union(
					new IntegerType(),
					new FloatType(),
					new StringType(),
					new BooleanType(),
					new ObjectType(Stringable::class),
					new NullType(),
				);
			case 'checkbox':
				return TypeCombinator::union(
					new IntegerType(),
					new FloatType(),
					new StringType(),
					new BooleanType(),
					new NullType(),
				);
			case 'choice':
				return $this->scalarChoice
					? TypeCombinator::union(
						new IntegerType(),
						new FloatType(),
						new StringType(),
						new BooleanType(),
						new ObjectType(Stringable::class),
						new ObjectType(BackedEnum::class),
						new NullType(),
					)
					: TypeCombinator::union(
						new StringType(),
						new IntegerType(),
						new ObjectType(BackedEnum::class),
						new NullType(),
					);
			case 'multichoice':
				return TypeCombinator::union(
					new IterableType(
						new MixedType(true),
						TypeCombinator::union(
							new StringType(),
							new IntegerType(),
							new BooleanType(),
							new FloatType(),
							new ObjectType(Stringable::class),
							new ObjectType(BackedEnum::class),
						),
					),
					new IntegerType(),
					new FloatType(),
					new StringType(),
					new BooleanType(),
					new NullType(),
				);
			case 'hidden':
				return TypeCombinator::union(
					new IntegerType(),
					new FloatType(),
					new StringType(),
					new BooleanType(),
					new ObjectType(Stringable::class),
					new ObjectType(BackedEnum::class),
					new NullType(),
				);
			case 'upload':
				return new MixedType();
			case 'datetime':
				return TypeCombinator::union(
					new ObjectType(DateTimeInterface::class),
					new StringType(),
					new IntegerType(),
					new NullType(),
				);
			case 'color':
				return TypeCombinator::union(
					new StringType(),
					new NullType(),
				);
			default:
				return new MixedType();
		}
	}

	/**
	 * The spec of a control whose class declares its write type: `type:<writeType>`, a choice control keeping its
	 * kind, `choice:<writeType>`, as Nette checks a written choice against the items whatever type it accepts.
	 */
	public static function withWriteType(?string $kindSpec, string $writeType): string
	{
		return (in_array($kindSpec, self::CHOICE_KINDS, true) ? $kindSpec : 'type') . ':' . $writeType;
	}

	/**
	 * @return string the spec without the declared write type: the built-in kind, `type` for any other control
	 */
	public static function kind(string $spec): string
	{
		$colon = strpos($spec, ':');

		return $colon === false ? $spec : (string) substr($spec, 0, $colon);
	}

	private function customType(string $spec): ?string
	{
		$colon = strpos($spec, ':');

		return $colon === false ? null : (string) substr($spec, $colon + 1);
	}

}
