<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Reflection\MethodReflection;

/**
 * A method's own declaration of a tag and the nearest declarations of the methods it overrides.
 */
final class ResolvedTag
{

	private MethodReflection $method;

	private ?TagDeclaration $own;

	/** @var list<TagDeclaration> */
	private array $inherited;

	/**
	 * @param list<TagDeclaration> $inherited
	 */
	public function __construct(MethodReflection $method, ?TagDeclaration $own, array $inherited)
	{
		$this->method = $method;
		$this->own = $own;
		$this->inherited = $inherited;
	}

	public function getMethod(): MethodReflection
	{
		return $this->method;
	}

	public function getOwn(): ?TagDeclaration
	{
		return $this->own;
	}

	/**
	 * @return list<TagDeclaration> one per overridden method writing the tag, nearest first
	 */
	public function getInherited(): array
	{
		return $this->inherited;
	}

	/**
	 * @return list<TagDeclaration> the inherited declarations valid where written
	 */
	public function getValidInherited(): array
	{
		$valid = [];
		foreach ($this->inherited as $declaration) {
			if ($declaration->getValue() !== null) {
				$valid[] = $declaration;
			}
		}

		return $valid;
	}

	/**
	 * The declaration in effect: the own one, else the inherited ones where valid and agreeing.
	 *
	 * @return TagDeclaration|null null without a tag, with no valid inherited one, or with disagreeing ones
	 */
	public function getEffective(): ?TagDeclaration
	{
		if ($this->own !== null) {
			return $this->own;
		}

		$valid = $this->getValidInherited();

		return $valid === [] || $this->isConflicting() ? null : $valid[0];
	}

	/**
	 * Whether the method has no own tag and inherits valid values that differ.
	 */
	public function isConflicting(): bool
	{
		if ($this->own !== null) {
			return false;
		}

		$valid = $this->getValidInherited();
		foreach ($valid as $declaration) {
			$value = $declaration->getValue();
			$first = $valid[0]->getValue();
			if ($value !== null && $first !== null && !$value->equals($first)) {
				return true;
			}
		}

		return false;
	}

}
