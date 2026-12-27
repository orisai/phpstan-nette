<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

class PassingHelper
{

	public function forward($holder): void
	{
		$this->drop($holder);
	}

	public function forwardTyped(Removing $holder): void
	{
		$this->drop($holder);
	}

	public function forwardAsData($holder): void
	{
		$this->read($holder);
	}

	/**
	 * @param mixed $holder
	 */
	private function read($holder): void
	{
		unset($holder['form']);
	}

	private function drop($holder): void
	{
		unset($holder['form']);
	}

}
