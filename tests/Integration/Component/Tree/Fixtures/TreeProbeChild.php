<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

use Nette\Application\UI\Component;

/**
 * @orisai-nette-component-scope anyone any
 */
final class TreeProbeChild extends Component
{

	/** @var list<callable(): void> */
	public array $onReload = [];

}
