<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

trait PrecisionOtherFill
{

	public function fill(): void
	{
		$this->template->other = 1;
	}

}
