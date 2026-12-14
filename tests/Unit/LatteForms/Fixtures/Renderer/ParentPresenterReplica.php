<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer;

/**
 * A parent reaching two offsets deep into a child control's form on one path only, the owner nameable.
 */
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
