<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

use Nette\Application\UI\Component;

final class TreeProbeContainer extends Component
{

	/** @var list<string> */
	public array $created = [];

	protected function createComponentChild(string $name): TreeProbeChild
	{
		$this->created[] = $name;

		return new TreeProbeChild();
	}

	protected function createComponentNothing(): void
	{
		$this->created[] = 'nothing';
	}

}
