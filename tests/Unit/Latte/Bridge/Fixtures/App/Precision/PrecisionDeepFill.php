<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

trait PrecisionDeepFill
{

	public function deep(): void
	{
		$this->template->deep = 1;
	}

}
