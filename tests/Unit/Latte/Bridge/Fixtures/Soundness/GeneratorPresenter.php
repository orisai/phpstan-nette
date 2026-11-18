<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Soundness;

use Generator;
use Nette\Application\UI\Presenter;

final class GeneratorPresenter extends Presenter
{

	public function renderIterated(): void
	{
		foreach ($this->rows() as $row) {
			$this->template->row = $row;
		}

		$this->template->afterLoop = 1;
	}

	public function renderKept(): void
	{
		$rows = $this->assigning();
		$this->template->kept = 1;
	}

	/**
	 * @return Generator<int>
	 */
	private function rows(): Generator
	{
		$this->template->beforeYield = 1;

		yield 1;

		$this->template->afterYield = 1;
	}

	/**
	 * @return Generator<int>
	 */
	private function assigning(): Generator
	{
		$this->template->fromGenerator = 1;

		yield 1;
	}

}
