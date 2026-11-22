<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

use Nette\Application\UI\Component;

final class TreeProbeChild extends Component
{

	/** @var list<callable(): void> */
	public array $onReload = [];

}
