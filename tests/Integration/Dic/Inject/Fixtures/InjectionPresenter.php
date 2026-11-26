<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Dic\Inject\Fixtures;

use Nette\Application\UI\Presenter;

class InjectionPresenter extends Presenter
{

	/** @inject */
	public InjectDependency $annotated;

	public ?InjectDependency $fromMethod = null;

	public function injectTarget(InjectDependency $dependency): void
	{
		$this->fromMethod = $dependency;
	}

	public function isInjected(): bool
	{
		return isset($this->annotated) && $this->fromMethod !== null;
	}

}
