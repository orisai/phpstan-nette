<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shapes;

use OriPhpstan\Nette\Forms\Shape\FormShape;

final class LocalAnswer
{

	private ?FormShape $shape;

	/** @var array<string, string> */
	private array $dependencies;

	private bool $created;

	private ?FormShape $rows;

	private ?string $control;

	private ?FormShape $handed;

	/**
	 * @param array<string, string> $dependencies
	 */
	public function __construct(
		?FormShape $shape,
		array $dependencies,
		bool $created = false,
		?FormShape $rows = null,
		?string $control = null,
		?FormShape $handed = null
	)
	{
		$this->shape = $shape;
		$this->dependencies = $dependencies;
		$this->created = $created;
		$this->rows = $rows;
		$this->control = $control;
		$this->handed = $handed;
	}

	/**
	 * Whether the object at the read is one the body created and no container holds, or one held below it, on every
	 * path reaching it: no component of the traced object, whose answer is the component's.
	 */
	public function isCreated(): bool
	{
		return $this->created;
	}

	/**
	 * The form at the read, the container holding the control at the read where the local holds a control, null where
	 * the trace knows none there on some path reaching it.
	 */
	public function getShape(): ?FormShape
	{
		return $this->shape;
	}

	/**
	 * The row of the replicator at the read, as the parent holding it builds its rows; null where the object is no
	 * replicator or no parent holds it.
	 */
	public function getRows(): ?FormShape
	{
		return $this->rows;
	}

	/**
	 * The name the container holds the control at the read under, null where the local holds no control.
	 */
	public function getControl(): ?string
	{
		return $this->control;
	}

	/**
	 * The form of a value the body stores or passes on, from there to where the body is left; null where the value is no
	 * form the body created.
	 */
	public function getHanded(): ?FormShape
	{
		return $this->handed;
	}

	/**
	 * @return array<string, string>
	 */
	public function getDependencies(): array
	{
		return $this->dependencies;
	}

}
