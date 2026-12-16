<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\LinkGenerator;

final class OpenLinks
{

	public function links(LinkGenerator $generator): void
	{
		$generator->link('Own:Open:missing');
		$generator->link('Own:LoneOpen:missing');
	}

}
