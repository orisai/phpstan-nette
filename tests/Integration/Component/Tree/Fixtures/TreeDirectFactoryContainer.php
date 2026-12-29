<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

use Nette\Application\UI\Component;

/**
 * @orisai-nette-component-scope anyone any
 */
final class TreeDirectFactoryContainer extends Component
{

	/** @var list<string> */
	public array $created = [];

	public function createDirectly(): TreeProbeChild
	{
		// @phpstan-ignore orisai.nette.component.directFactoryCall
		return $this->createComponentChild();
	}

	public function assignCreated(): TreeProbeChild
	{
		$child = $this->createComponentChild();
		$this['child'] = $child;

		return $child;
	}

	public function addCreated(): TreeProbeChild
	{
		$this->addComponent($child = $this->createComponentChild(), 'child');

		return $child;
	}

	protected function createComponentChild(): TreeProbeChild
	{
		$this->created[] = 'child';

		return new TreeProbeChild();
	}

}
