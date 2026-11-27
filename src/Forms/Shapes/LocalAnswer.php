<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

use OriPhpstan\Nette\Forms\Shape\FormShape;

final class LocalAnswer
{

	private ?FormShape $shape;

	private ?FormShape $left;

	/** @var array<string, string> */
	private array $dependencies;

	private bool $created;

	private bool $thrown;

	/**
	 * @param array<string, string> $dependencies
	 */
	public function __construct(
		?FormShape $shape,
		?FormShape $left,
		array $dependencies,
		bool $created = false,
		bool $thrown = false
	)
	{
		$this->shape = $shape;
		$this->left = $left;
		$this->dependencies = $dependencies;
		$this->created = $created;
		$this->thrown = $thrown;
	}

	// Whether no path returns from the body, so the form where it is left is the form where every path throws.
	public function isThrown(): bool
	{
		return $this->thrown;
	}

	// Whether the form at the read is one the body created and no container holds, on every path reaching it.
	public function isCreated(): bool
	{
		return $this->created;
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
