<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Support\Tag;

use PHPStan\Reflection\MethodReflection;

/**
 * A method whose own docblock writes the tag, with the value valid there.
 */
final class TagDeclaration
{

	private MethodReflection $method;

	private string $docComment;

	private ?TagValue $value;

	public function __construct(MethodReflection $method, string $docComment, ?TagValue $value)
	{
		$this->method = $method;
		$this->docComment = $docComment;
		$this->value = $value;
	}

	public function getMethod(): MethodReflection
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

	public function describeMethod(): string
	{
		return $this->method->getDeclaringClass()->getName() . '::' . $this->method->getName() . '()';
	}

}
