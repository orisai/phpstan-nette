<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Nette\Application\UI\Presenter;

final class KeptGridFactory
{

	private KeptGridCreator $creator;

	public function __construct(KeptGridCreator $creator)
	{
		$this->creator = $creator;
	}

	public function create(Presenter $parent): KeptGrid
	{
		$grid = $this->creator->create();
		$grid::addSignalAction($parent, $grid, 'edit');

		return $grid;
	}

}
