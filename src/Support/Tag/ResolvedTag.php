<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;

/**
 * A method's or a class's own declaration of a tag and the nearest declarations of what it overrides or extends.
 */
final class ResolvedTag
{

	private ClassReflection $class;

	private ?MethodReflection $method;

	private ?TagDeclaration $own;

	/** @var list<TagDeclaration> */
	private array $inherited;

	/**
	 * @param list<TagDeclaration> $inherited
	 */
	private function __construct(
		ClassReflection $class,
		?MethodReflection $method,
		?TagDeclaration $own,
		array $inherited
	)
	{
		$this->class = $class;
		$this->method = $method;
		$this->own = $own;
		$this->inherited = $inherited;
	}

	/**
	 * @param list<TagDeclaration> $inherited
	 */
	public static function ofMethod(MethodReflection $method, ?TagDeclaration $own, array $inherited): self
	{
		return new self($method->getDeclaringClass(), $method, $own, $inherited);
	}

	/**
	 * @param list<TagDeclaration> $inherited
	 */
	public static function ofClass(ClassReflection $class, ?TagDeclaration $own, array $inherited): self
	{
		return new self($class, null, $own, $inherited);
	}

	public function getClass(): ClassReflection
	{
		return $this->class;
	}

	/**
	 * @return MethodReflection|null null for a class tag
	 */
	public function getMethod(): ?MethodReflection
	{
		return $this->method;
	}

	/**
	 * @return string `Class::method()` or `Class`
	 */
	public function describe(): string
	{
		return $this->class->getName() . ($this->method === null ? '' : '::' . $this->method->getName() . '()');
	}

	public function getOwn(): ?TagDeclaration
	{
		return $this->own;
	}

	/**
	 * @return list<TagDeclaration> one per overridden method or ancestor writing the tag, nearest first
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
	 * Whether the method or class has no own tag and inherits valid values that differ.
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
