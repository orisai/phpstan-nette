<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;

/**
 * A method or a class whose own docblock writes the tag, with the value valid there.
 */
final class TagDeclaration
{

	private ClassReflection $class;

	private ?MethodReflection $method;

	private string $docComment;

	private ?TagValue $value;

	private function __construct(
		ClassReflection $class,
		?MethodReflection $method,
		string $docComment,
		?TagValue $value
	)
	{
		$this->class = $class;
		$this->method = $method;
		$this->docComment = $docComment;
		$this->value = $value;
	}

	public static function ofMethod(MethodReflection $method, string $docComment, ?TagValue $value): self
	{
		return new self($method->getDeclaringClass(), $method, $docComment, $value);
	}

	public static function ofClass(ClassReflection $class, string $docComment, ?TagValue $value): self
	{
		return new self($class, null, $docComment, $value);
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

	public function getDocComment(): string
	{
		return $this->docComment;
	}

	/**
	 * @return TagValue|null null where no occurrence is valid where written
	 */
	public function getValue(): ?TagValue
	{
		return $this->value;
	}

	/**
	 * @return string `Class::method()` or `Class`
	 */
	public function describe(): string
	{
		return $this->class->getName() . ($this->method === null ? '' : '::' . $this->method->getName() . '()');
	}

}
