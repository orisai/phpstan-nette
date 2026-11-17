<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Precision;

final class PrecisionFacade
{

	public function getProject(int $id): string
	{
		return (string) $id;
	}

}
