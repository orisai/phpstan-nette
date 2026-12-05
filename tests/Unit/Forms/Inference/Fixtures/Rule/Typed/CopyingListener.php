<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule\Typed;

final class CopyingListener implements Listener
{

	/** @var list<Handing> */
	public array $copies = [];

	public function created(Handing $handing): void
	{
		$this->copies[] = clone $handing;
	}

}
