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
		$typeArr = ['a' => 'A'];
		$grid = $this->creator->create();
		$owned = new KeptGrid($parent);
		$owned->addColumnText('type', 'Type')
			->setCustomRender(function (array $row) use ($typeArr) {
				return $typeArr[$row['type']] ?? $this->fallback();
			});
		$owned::addSignalAction($parent, $owned, 'edit', function (array $item): bool {
			return $this->allowed($item);
		});
		$grid->addColumnText('type', 'Type')
			->setCustomRender(function (array $row) use ($typeArr) {
				return $typeArr[$row['type']] ?? $this->fallback();
			});
		$grid::addSignalAction($parent, $grid, 'edit', function (array $item): bool {
			return $this->allowed($item);
		});

		return $grid;
	}

	private function fallback(): string
	{
		return '';
	}

	/**
	 * @param array<string, mixed> $item
	 */
	private function allowed(array $item): bool
	{
		return $item !== [];
	}

}
