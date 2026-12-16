<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\LinkGenerator;

final class LinkGeneratorLinks
{

	public function links(LinkGenerator $generator): void
	{
		$generator->link('Target:show', ['id' => 1]);
		$generator->link('Target:show');
		$generator->link('show');
		$generator->link('Target:show', [1, 2]);
		$generator->link('Target:edit', ['id' => 1, 'lang' => 'cs']);
	}

}
