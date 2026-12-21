<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Passed;

use Nette\Application\UI\Presenter;

final class FollowingPresenter extends Presenter
{

	private PassedHelper $helper;

	public function __construct(PassedHelper $helper)
	{
		parent::__construct();
		$this->helper = $helper;
	}

	public function actionShow(): void
	{
		passed_read($this);
		PassedHelper::named(1, presenter: $this);
		PassedChildHelper::viaParent($this);
		$this->helper->viaParameter($this->helper, $this);
		$this->helper->viaMethod($this);
		new PassedHolder($this);
		new PassedNoConstructor($this);
		new \stdClass($this);
		$this->own($this);
	}

	private function own(Presenter $presenter): void
	{
		if ($presenter !== null && !$presenter->isAjax() && $presenter == $this && isset($presenter->template)) {
			$presenter->getRequest()->getParameter('fromRequest');
		}

		$presenter->getRequest();
		$presenter = $this;
	}

}
