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

	/** @var list<FormShape> */
	private array $handed;

	private bool $inPlace;

	/**
	 * @param array<string, string> $dependencies
	 * @param list<FormShape> $handed
	 */
	public function __construct(
		?FormShape $shape,
		array $dependencies,
		bool $created = false,
		?FormShape $rows = null,
		?string $control = null,
		array $handed = [],
		bool $inPlace = false
	)
	{
		$this->shape = $shape;
		$this->dependencies = $dependencies;
		$this->created = $created;
		$this->rows = $rows;
		$this->control = $control;
		$this->handed = $handed;
		$this->inPlace = $inPlace;
	}

	/**
	 * Whether the read is in a closure running only where the body stands, the form taken at its runs.
	 */
	public function isInPlace(): bool
	{
		return $this->inPlace;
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
	 * The forms a value the body stores or passes on may be, each from there to where the body is left; empty where the
	 * value is no form the body created.
	 *
	 * @return list<FormShape>
	 */
	public function getHanded(): array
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
