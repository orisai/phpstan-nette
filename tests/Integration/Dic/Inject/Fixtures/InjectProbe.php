<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures;

use Nette\DI\Attributes\Inject;

class InjectProbe
{

	/** @inject */
	public InjectDependency $annotated;

	#[Inject]
	public InjectDependency $attributed;

	public ?InjectDependency $fromMethod = null;

	public ?InjectDependency $fromParentMethod = null;

	public ?InjectDependency $fromProtected = null;

	public function injectFromParent(InjectDependency $dependency): void
	{
		$this->fromParentMethod = $dependency;
	}

	protected function injectProtected(InjectDependency $dependency): void
	{
		$this->fromProtected = $dependency;
	}

}
