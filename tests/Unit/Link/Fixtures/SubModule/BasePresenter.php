<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\SubModule;

use Nette\Application\UI\Presenter;

abstract class BasePresenter extends Presenter
{

	public function linksOfTheBase(): void
	{
		$this->link('save!');
		$this->link('nope!');
		$this->link('Sign:in');
		$this->link('Front:');
		$this->link(':Sub:Sign:in');
	}

}
