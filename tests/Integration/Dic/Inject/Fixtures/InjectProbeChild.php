<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures;

final class InjectProbeChild extends InjectProbe
{

	/** @var list<string> */
	public array $order = [];

	public function injectChild(InjectDependency $dependency): void
	{
		$this->order[] = 'child';
		$this->fromMethod = $dependency;
	}

	public function injectFromParent(InjectDependency $dependency): void
	{
		$this->order[] = 'fromParent';
		parent::injectFromParent($dependency);
	}

}
