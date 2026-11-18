<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Presenter;
use function register_shutdown_function;

final class KeptCallablePresenter extends Presenter
{

	private KeptGridFactory $gridFactory;

	public function __construct(KeptGridFactory $gridFactory)
	{
		parent::__construct();
		$this->gridFactory = $gridFactory;
	}

	public function renderDefault(): void
	{
		$grid = $this->createComponentGrid();
		$this->template->shown = 1;
	}

	public function renderReference(): void
	{
		$template = $this->template;
		KeptGrid::addKeptByReference(new KeptGrid(), $template);
		$this->template->shown = 1;
	}

	public function renderUnreadable(): void
	{
		$template = $this->template;
		register_shutdown_function([$template, 'render']);
		$this->template->shown = 1;
	}

	protected function createComponentGrid(): KeptGrid
	{
		return $this->gridFactory->create($this);
	}

}
