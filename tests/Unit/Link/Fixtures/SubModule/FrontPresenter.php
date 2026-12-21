<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\SubModule;

class FrontPresenter extends BasePresenter
{

	public function handleSave(): void
	{
	}

	public function linksOfAConcreteBase(): void
	{
		$this->link('remove!');
	}

}
