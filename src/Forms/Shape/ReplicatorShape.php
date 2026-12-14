<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Shape;

final class ReplicatorShape
{

	private FormShape $inner;

	private FormShape $own;

	public function __construct(FormShape $inner, FormShape $own)
	{
		$this->inner = $inner;
		$this->own = $own;
	}

	public function getInner(): FormShape
	{
		return $this->inner;
	}

	/**
	 * The children added straight onto the value addDynamic()/addMultiplier() returns
	 * (`$rows->addSubmit('addNode', …)`), unlike the row shape getInner().
	 */
	public function getOwn(): FormShape
	{
		return $this->own;
	}

}
