<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

// A parent reaching two offsets deep into a child control's
// form on one code path only. The owner IS nameable here ($this['nexusManage']), so the fact is keyed
// to the class that createComponentNexusManage returns.
final class ParentPresenterReplica
{

	public function createComponentNexusManage(): NexusManageRenderer
	{
		return new NexusManageRenderer();
	}

	public function actionEdit(): void
	{
		$this['nexusManage']['nexusForm']->addSubmit('files_submit');
	}

}
