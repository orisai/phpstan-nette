<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing\ComponentTree;

/**
 * A factory method: the class of the child it creates and the position of the argument naming it.
 */
final class ContainerFactory
{

	/** @var class-string */
	private string $class;

	private int $nameArgument;

	/**
	 * @param class-string $class
	 */
	public function __construct(string $class, int $nameArgument)
	{
		$this->class = $class;
		$this->nameArgument = $nameArgument;
	}

	/**
	 * @return class-string
	 */
	public function getClass(): string
	{
		return $this->class;
	}

	public function getNameArgument(): int
	{
		return $this->nameArgument;
	}

}
