<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures;

use Nette\Application\UI\Presenter;

final class OwnFilesPresenter extends Presenter
{

	/**
	 * @return list<string>
	 */
	public function formatTemplateFiles(): array
	{
		return [__DIR__ . '/page.latte'];
	}

}
