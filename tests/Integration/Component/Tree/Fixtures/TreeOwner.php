<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree\Fixtures;

use Closure;
use Nette\Application\UI\Control;
use Nette\ComponentModel\Container;
use function array_map;

class TreeOwner extends Control
{

	public bool $flag = false;

	public function __construct()
	{
		$this->addComponent(new TreeProbeChild(), 'added');
		$this['assigned'] = new TreeLeaf();
		if ($this->flag) {
			$this->addComponent(new TreeProbeChild(), 'conditional');
		}

		$this->addComponent(new TreeProbeChild(), 'removed');
		$this->removeComponent($this['removed']);
		$this->addComponent(new TreeProbeChild(), 'unset');
		unset($this['unset']);
	}

	protected function createComponentGrid(): TreeProbeChild
	{
		$grid = new TreeProbeChild();
		$grid->onReload[] = static function (): void {
		};

		return $grid;
	}

	protected function createComponentEither(): Container
	{
		array_map(static function (TreeLeaf $leaf): TreeLeaf {
			$leaf->getName();

			return $leaf;
		}, []);
		if ($this->flag) {
			return new TreeProbeChild();
		}

		return new TreeOtherChild();
	}

	protected function createComponentDeclared(): TreeLeaf
	{
		return $this->make();
	}

	protected function createComponentReader(): TreeProbeChild
	{
		$this['grid']->onReload[] = static function (): void {
		};

		return new TreeProbeChild();
	}

	protected function createComponentCycleA(): TreeProbeChild
	{
		$this['cycleB'];

		return new TreeProbeChild();
	}

	protected function createComponentCycleB(): TreeOtherChild
	{
		$this['cycleA'];

		return new TreeOtherChild();
	}

	protected function createComponentNested(): TreeOtherChild
	{
		$nested = new TreeOtherChild();
		$nested->addComponent(new TreeLeaf(), 'inner');

		return $nested;
	}

	protected function createComponentPruned(): TreeOtherChild
	{
		$pruned = new TreeOtherChild();
		$pruned->addComponent(new TreeLeaf(), 'removed');
		$pruned->removeComponent($pruned['removed']);
		$pruned['unset'] = new TreeLeaf();
		unset($pruned['unset']);
		$pruned->addComponent(new TreeLeaf(), 'kept');

		return $pruned;
	}

	protected function createComponentSwept(): TreeOtherChild
	{
		$swept = new TreeOtherChild();
		$swept->addComponent(new TreeOtherChild(), 'inner');
		foreach ($swept->getComponents() as $child) {
			$child->addComponent(new TreeLeaf(), 'mark');
		}

		return $swept;
	}

	protected function createComponentLoop(): TreeProbeChild
	{
		$this['loop'];

		return new TreeProbeChild();
	}

	public function appendToAnUnknownChild(): void
	{
		$this['declared']->onReload[] = static function (): void {
		};
	}

	protected function createComponentSelfAdding(): void
	{
		$this->addComponent(new TreeLeaf(), 'selfAdding');
	}

	protected function createComponentDynamic(): TreeOtherChild
	{
		$dynamic = new TreeOtherChild();
		$dynamic->addComponent(new TreeLeaf(), $this->name());

		return $dynamic;
	}

	private function make(): TreeLeaf
	{
		return Closure::fromCallable([$this, 'unread'])();
	}

	private function name(): string
	{
		return 'x';
	}

}
