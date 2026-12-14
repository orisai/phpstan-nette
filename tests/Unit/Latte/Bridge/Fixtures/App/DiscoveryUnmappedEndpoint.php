<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App;

use Nette\Application\UI\Presenter;

// Not *Presenter-named: the fixture mapping mask reverse-maps App\*Presenter only,
// so this class stands for a presenter the mapping does not reverse-map.
final class DiscoveryUnmappedEndpoint extends Presenter
{

	public function actionDefault(): void
	{
	}

}
