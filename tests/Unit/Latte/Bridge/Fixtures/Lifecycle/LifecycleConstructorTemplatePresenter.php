<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Lifecycle;

use Nette\Application\UI\Presenter;

final class LifecycleConstructorTemplatePresenter extends Presenter
{

	public function __construct(bool $early)
	{
		parent::__construct();
		if ($early) {
			$this->getTemplate()->early = 1;
			$this->template->setFile(__DIR__ . '/other.latte');
		}
	}

	public function renderDefault(): void
	{
		$this->template->late = 1;
		$this->template->setFile(__DIR__ . '/lifecycle.latte');
	}

}
