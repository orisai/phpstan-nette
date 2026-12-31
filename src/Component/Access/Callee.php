<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use PHPStan\Reflection\ClassReflection;

/**
 * A function or method a component is handed to.
 */
final class Callee
{

	private string $name;

	private ?ClassReflection $class;

	private ?string $file;

	private ?string $declaringClass;

	/**
	 * @param string $name without its class
	 * @param ClassReflection|null $class the class it runs on, null for a function
	 * @param string|null $file null for PHP's own
	 * @param string|null $declaringClass the class or trait its body is written in
	 */
	public function __construct(string $name, ?ClassReflection $class, ?string $file, ?string $declaringClass)
	{
		$this->name = $name;
		$this->class = $class;
		$this->file = $file;
		$this->declaringClass = $declaringClass;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getClass(): ?ClassReflection
	{
		return $this->class;
	}

	public function getFile(): ?string
	{
		return $this->file;
	}

	public function getDeclaringClass(): ?string
	{
		return $this->declaringClass;
	}

	/**
	 * As describe(), by the class or the trait the body is written in, which is one whatever class runs it.
	 */
	public function describeDeclared(): string
	{
		return $this->declaringClass === null ? $this->describe() : $this->declaringClass . '::' . $this->name . '()';
	}

	public function describe(): string
	{
		if ($this->class === null) {
			return $this->name . '()';
		}

		return $this->name === '__construct'
			? 'the constructor of ' . $this->class->getDisplayName()
			: $this->class->getDisplayName() . '::' . $this->name . '()';
	}

}
