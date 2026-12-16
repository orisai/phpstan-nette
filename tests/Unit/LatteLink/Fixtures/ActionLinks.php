<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\LinkGenerator;

final class ActionLinks
{

	public function links(LinkGenerator $generator): void
	{
		$generator->link('Pages:Page:missing');
		$generator->link('Pages:Page:');
		$generator->link('Pages:Page:shown');
		$generator->link('Pages:Page:withAction');
		$generator->link('Pages:Page:withRender');
		$generator->link('Pages:Export:export');
		$generator->link('Pages:Export:other');
		$generator->link('Pages:View:missing');
		$generator->link('Pages:Guarded:missing');
		$generator->link('Pages:Redirect:missing');
		$generator->link('Own:OwnFiles:missing');
		$generator->link('Own:TryCall:missing');
		$generator->link('Own:OutsideBased:missing');
		$generator->link('Pages:Page:missing', [1]);
		$generator->link('Nette:Micro:');
		$generator->link('Own:Forbidding:missing');
	}

}
