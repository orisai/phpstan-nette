<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog;

use OriPhpstan\Nette\Component\Shape\Certainty;
use PHPStan\Type\Accessory\AccessoryNonEmptyStringType;
use PHPStan\Type\NullType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

final class ControlValueResolution
{

	public const KIND_VALUE = 'value';

	public const KIND_OMITTED = 'omitted';

	public const KIND_UNKNOWN_TYPE = 'unknown_type';

	private string $kind;

	private ?Type $valueType;

	private ?string $controlClass;

	private bool $nullable;

	private ?string $acceptedSetSpec;

	private bool $required;

	private string $omission = Certainty::NEVER;

	private ?Type $unvalidatedExtra = null;

	private ?string $writeType = null;

	public function __construct(
		string $kind,
		?Type $valueType,
		?string $controlClass = null,
		bool $nullable = false,
		?string $acceptedSetSpec = null,
		bool $required = false
	)
	{
		$this->kind = $kind;
		$this->valueType = $valueType;
		$this->controlClass = $controlClass;
		$this->nullable = $nullable;
		$this->acceptedSetSpec = $acceptedSetSpec;
		$this->required = $required;
	}

	public static function applyNullable(self $r): self
	{
		if ($r->getKind() === self::KIND_VALUE && $r->getValueType() !== null) {
			// A nullable string control returns null for an empty value, so its non-null value is non-empty.
			$base = $r->getValueType();
			if ($base->isString()->yes()) {
				$base = TypeCombinator::intersect($base, new AccessoryNonEmptyStringType());
			}

			$copy = clone $r;
			$copy->valueType = TypeCombinator::union($base, new NullType());
			$copy->nullable = true;

			return $copy;
		}

		return $r;
	}

	public function withRequired(): self
	{
		$copy = clone $this;
		$copy->required = true;

		return $copy;
	}

	public function withOmitted(): self
	{
		$copy = clone $this;
		$copy->omission = Certainty::HAPPENS;

		return $copy;
	}

	public function withOmissionMaybe(): self
	{
		$copy = clone $this;
		$copy->omission = Certainty::MAYBE;

		return $copy;
	}

	public function withOmissionUnknown(): self
	{
		$copy = clone $this;
		$copy->omission = Certainty::UNKNOWN;

		return $copy;
	}

	public function withValueType(Type $valueType): self
	{
		$copy = clone $this;
		$copy->valueType = $valueType;

		return $copy;
	}

	public function withUnvalidatedExtra(?Type $unvalidatedExtra): self
	{
		$copy = clone $this;
		$copy->unvalidatedExtra = $unvalidatedExtra;

		return $copy;
	}

	public function withAcceptedSetSpec(string $acceptedSetSpec): self
	{
		$copy = clone $this;
		$copy->acceptedSetSpec = $acceptedSetSpec;

		return $copy;
	}

	public function getKind(): string
	{
		return $this->kind;
	}

	public function getValueType(): ?Type
	{
		return $this->valueType;
	}

	public function getControlClass(): ?string
	{
		return $this->controlClass;
	}

	public function isNullable(): bool
	{
		return $this->nullable;
	}

	public function isRequired(): bool
	{
		return $this->required;
	}

	public function getOmission(): string
	{
		return $this->omission;
	}

	public function withWriteType(string $writeType): self
	{
		$copy = clone $this;
		$copy->writeType = $writeType;

		return $copy;
	}

	/**
	 * @return string|null the built-in spec of the control's kind, which the modifiers read
	 */
	public function getAcceptedSetSpec(): ?string
	{
		return $this->acceptedSetSpec;
	}

	/**
	 * @return string|null the spec a write is checked against: the kind's, with the declared write type where there is
	 *     one (ControlAcceptedTypeResolver)
	 */
	public function getWriteSpec(): ?string
	{
		return $this->writeType === null
			? $this->acceptedSetSpec
			: ControlAcceptedTypeResolver::withWriteType($this->acceptedSetSpec, $this->writeType);
	}

	public function getUnvalidatedExtra(): ?Type
	{
		return $this->unvalidatedExtra;
	}

}
