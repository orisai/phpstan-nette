<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

use OriPhpstan\Nette\Component\Shape\Certainty;
use PHPStan\Type\Accessory\AccessoryNonEmptyStringType;
use PHPStan\Type\Accessory\NonEmptyArrayType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function count;
use function ltrim;
use function strncmp;
use function strpos;

final class ComponentSlot
{

	private string $name;

	private Type $valueType;

	private string $presence;

	/** @var list<string> */
	private array $contributingNodeIds;

	/** @var list<string>|null */
	private ?array $controlClasses;

	private bool $nullable;

	private ?string $acceptedSetSpec;

	private bool $required;

	private bool $typeOpaque;

	private string $omission;

	private ?Type $unvalidatedExtra;

	/** @var array<string, ScopedSubmitter> */
	private array $scopedOutBy = [];

	private ?self $beforeScopes = null;

	private bool $emptyFilled;

	/** @param list<string> $contributingNodeIds */
	public function __construct(
		string $name,
		Type $valueType,
		string $presence,
		array $contributingNodeIds,
		?string $controlClass = null,
		bool $nullable = false,
		?string $acceptedSetSpec = null,
		bool $required = false,
		bool $typeOpaque = false,
		string $omission = Certainty::NEVER,
		?Type $unvalidatedExtra = null
	)
	{
		$this->name = $name;
		$this->valueType = $valueType;
		$this->presence = $presence;
		$this->contributingNodeIds = $contributingNodeIds;
		$this->controlClasses = $controlClass === null ? null : [ltrim($controlClass, '\\')];
		$this->nullable = $nullable;
		$this->acceptedSetSpec = $acceptedSetSpec;
		$this->required = $required;
		$this->typeOpaque = $typeOpaque;
		$this->omission = $omission;
		$this->unvalidatedExtra = $unvalidatedExtra;
		$this->emptyFilled = $acceptedSetSpec !== null && strncmp($acceptedSetSpec, 'choice', 6) === 0;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getValueType(): Type
	{
		return $this->unvalidatedExtra === null
			? $this->valueType
			: TypeCombinator::union($this->valueType, $this->unvalidatedExtra);
	}

	public function getValidatedValueType(): Type
	{
		return $this->valueType;
	}

	public function getUnvalidatedExtra(): ?Type
	{
		return $this->unvalidatedExtra;
	}

	public function getPresence(): string
	{
		return $this->presence;
	}

	/** @return list<string> */
	public function getContributingNodeIds(): array
	{
		return $this->contributingNodeIds;
	}

	public function getControlClass(): ?string
	{
		return $this->controlClasses === null || count($this->controlClasses) !== 1
			? null
			: $this->controlClasses[0];
	}

	public function getControlType(): ?Type
	{
		if ($this->controlClasses === null) {
			return null;
		}

		$types = array_map(static fn (string $cls): Type => new ObjectType($cls), $this->controlClasses);

		return count($types) === 1 ? $types[0] : TypeCombinator::union(...$types);
	}

	/** @return list<string>|null */
	public function getControlClasses(): ?array
	{
		return $this->controlClasses;
	}

	public function isNullable(): bool
	{
		return $this->nullable;
	}

	public function isRequired(): bool
	{
		return $this->required;
	}

	public function isTypeOpaque(): bool
	{
		return $this->typeOpaque;
	}

	/**
	 * Whether Nette's isOmitted() drops the control from getValues(), independent of its presence.
	 *
	 * @return string NEVER always in the values, HAPPENS always dropped, MAYBE dropped on some path, UNKNOWN decided
	 *     by a value the analysis cannot read
	 */
	public function getOmission(): string
	{
		return $this->omission;
	}

	/**
	 * Whether the control is omitted on every path (setDisabled()/setOmitted(true)): still a reachable component,
	 * but excluded from getValues().
	 */
	public function isOmitted(): bool
	{
		return $this->omission === Certainty::HAPPENS;
	}

	/**
	 * Whether the value may be absent from getValues(): the presence is MAYBE, or the omission MAYBE or UNKNOWN.
	 */
	public function valueMaybeAbsent(): bool
	{
		return $this->presence === Certainty::MAYBE
			|| $this->omission === Certainty::MAYBE
			|| $this->omission === Certainty::UNKNOWN;
	}

	public function getAcceptedSetSpec(): ?string
	{
		return $this->acceptedSetSpec;
	}

	/**
	 * The value type once the field passed its required validation: isFilled() rejects null and [], and '' but of a
	 * single choice, where it is an item's key.
	 */
	public function getFilledValueType(): Type
	{
		if (!$this->required) {
			return $this->valueType;
		}

		$parts = [];
		foreach (self::members(TypeCombinator::removeNull($this->valueType)) as $part) {
			if ($part->isString()->yes() && !$this->emptyFilled) {
				$parts[] = TypeCombinator::intersect($part, new AccessoryNonEmptyStringType());
			} elseif ($part->isArray()->yes()) {
				$parts[] = TypeCombinator::intersect($part, new NonEmptyArrayType());
			} else {
				$parts[] = $part;
			}
		}

		$filled = TypeCombinator::union(...$parts);

		return $filled instanceof NeverType ? $this->valueType : $filled;
	}

	/**
	 * Whether Nette takes '' for a filled value of the control: the key of an item of a single choice.
	 */
	public function isEmptyFilled(): bool
	{
		return $this->emptyFilled;
	}

	public function withEmptyFilled(bool $emptyFilled): self
	{
		$copy = clone $this;
		$copy->emptyFilled = $emptyFilled;

		return $copy;
	}

	/**
	 * The slot of a choice control whose items code outside the builder may have set too: its value is a key of either.
	 */
	public function withItemsOf(self $later): self
	{
		if (
			$this->acceptedSetSpec === null
			|| strpos($this->acceptedSetSpec, 'choice') === false
			|| $later->acceptedSetSpec !== $this->acceptedSetSpec
		) {
			return $this;
		}

		$copy = clone $this;
		$copy->valueType = TypeCombinator::union($this->valueType, $later->valueType);

		return $copy;
	}

	/** @return list<Type> */
	private static function members(Type $type): array
	{
		return $type instanceof UnionType ? $type->getTypes() : [$type];
	}

	public function withPresence(string $presence): self
	{
		if ($this->presence === $presence) {
			return $this;
		}

		$copy = clone $this;
		$copy->presence = $presence;

		return $copy;
	}

	/** @param list<string>|null $controlClasses */
	public function withControlClasses(?array $controlClasses): self
	{
		$copy = clone $this;
		$copy->controlClasses = $controlClasses;

		return $copy;
	}

	public function withOmissionMaybe(): self
	{
		if ($this->omission !== Certainty::NEVER) {
			return $this;
		}

		$copy = clone $this;
		$copy->omission = Certainty::MAYBE;

		return $copy;
	}

	/**
	 * The scoped buttons whose validation scope leaves the control out: when one of them submits, getValues() does
	 * not read it. Which of them reach a getValues() call is the call's context (SubmitterContext).
	 *
	 * @return array<string, ScopedSubmitter>
	 */
	public function getScopedOutBy(): array
	{
		return $this->scopedOutBy;
	}

	public function withScopedOutBy(ScopedSubmitter $submitter): self
	{
		$copy = clone $this;
		$copy->scopedOutBy[$submitter->getKey()] = $submitter;

		return $copy;
	}

	/**
	 * The slot before the scoped buttons reaching a read made it missing (SubmitterContext), for a read deciding again.
	 */
	public function getBeforeScopes(): self
	{
		return $this->beforeScopes ?? $this;
	}

	public function withBeforeScopes(self $slot): self
	{
		$copy = clone $this;
		$copy->beforeScopes = $slot->getBeforeScopes();

		return $copy;
	}

	/** @param array<string, ScopedSubmitter> $submitters */
	public function withScopedOutBySet(array $submitters): self
	{
		$copy = clone $this;
		$copy->scopedOutBy = $submitters;

		return $copy;
	}

	public function withOmitted(): self
	{
		if ($this->omission === Certainty::HAPPENS) {
			return $this;
		}

		$copy = clone $this;
		$copy->omission = Certainty::HAPPENS;

		return $copy;
	}

	public function mergeDuplicate(self $other): self
	{
		// Presence and omission are independent axes: a branch omitting the control does not make it less present.
		$result = new self(
			$this->name,
			TypeCombinator::union($this->valueType, $other->valueType),
			Certainty::join($this->presence, $other->presence),
			array_values(array_unique(array_merge($this->contributingNodeIds, $other->contributingNodeIds))),
			null,
			$this->nullable || $other->nullable,
			$this->acceptedSetSpec === $other->acceptedSetSpec ? $this->acceptedSetSpec : null,
			$this->required && $other->required,
			$this->typeOpaque || $other->typeOpaque,
			Certainty::join($this->omission, $other->omission),
			$this->unvalidatedExtra === null || $other->unvalidatedExtra === null
				? $this->unvalidatedExtra ?? $other->unvalidatedExtra
				: TypeCombinator::union($this->unvalidatedExtra, $other->unvalidatedExtra),
		);

		$result->controlClasses = $this->controlClasses === null || $other->controlClasses === null
			? null
			: array_values(array_unique(array_merge($this->controlClasses, $other->controlClasses)));
		$result->scopedOutBy = $this->scopedOutBy + $other->scopedOutBy;
		$result->emptyFilled = $this->emptyFilled || $other->emptyFilled;

		return $result;
	}

}
