<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

use OriPhpstan\Nette\Forms\Shape\FormShape;

final class LocalAnswer
{

	private ?FormShape $shape;

	private ?FormShape $left;

	/** @var array<string, string> */
	private array $dependencies;

	/**
	 * @param array<string, string> $dependencies
	 */
	public function __construct(?FormShape $shape, ?FormShape $left, array $dependencies)
	{
		$this->shape = $shape;
		$this->left = $left;
		$this->dependencies = $dependencies;
	}

	// The form at the read, null where the trace knows none there on some path reaching it.
	public function getShape(): ?FormShape
	{
		return $this->shape;
	}

	// The form where the body returns (where it never does, where it is left otherwise), null where the trace knows none
	// there on some path leaving it.
	public function getLeft(): ?FormShape
	{
		return $this->left;
	}

	/**
	 * @return array<string, string>
	 */
	public function getDependencies(): array
	{
		return $this->dependencies;
	}

}
