<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Fixtures\Tracing\Debug;

use function OriPhpstan\Nette\Tracing\Testing\dumpTrace;

final class PanelBuilding
{

	public function build(bool $withFooter): void
	{
		$panel = new Panel();
		$panel->addComponent(new Panel(), 'header');
		if ($withFooter) {
			$panel->addComponent(new Panel(), 'footer');
		}

		$panel->removeComponent($panel->getComponent('header'));
		dumpTrace($panel);
	}

}
