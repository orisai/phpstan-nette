<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Tracing\Fixtures\Soundness;

final class References
{

	/** @var mixed */
	public $property;

	public function outParameter(): void
	{
		$out = null;
		$this->fill($out);
		mark('out', $out);
	}

	public function inAndOutParameter(): void
	{
		$value = new Traced();
		$this->keep($value);
		mark('kept', $value);
	}

	public function alias(): void
	{
		$value = null;
		$alias = &$value;
		$alias = new Traced();
		mark('value', $value);
		$value = null;
		mark('alias', $alias);
	}

	public function aliasBroken(): void
	{
		$value = null;
		$alias = &$value;
		unset($alias);
		$alias = new Traced();
		mark('value', $value);
	}

	public function referenceToAProperty(): void
	{
		$alias = &$this->property;
		$alias = new Traced();
	}

	public function staticVariable(): void
	{
		static $kept = null;
		$kept = new Traced();
	}

	/**
	 * @param mixed $out
	 */
	private function fill(&$out): void
	{
		$out = new Traced();
	}

	/**
	 * @param mixed $value
	 */
	private function keep(&$value): void
	{
		mark('inKeep', $value);
	}

}
