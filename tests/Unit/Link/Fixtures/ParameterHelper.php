<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class ParameterHelper
{

	public function read(Presenter $presenter): void
	{
		if ($presenter instanceof DelegatingPresenter) {
			$presenter->getParameter('byHelper');
		}

		$this->deeper($presenter);
	}

	public static function fromStatic(Presenter $presenter): string
	{
		return (string) $presenter->getParameter('byStatic');
	}

	private function deeper(Presenter $presenter): void
	{
		$alias = $presenter;
		$alias->getParameters()['deep'];
	}

}
