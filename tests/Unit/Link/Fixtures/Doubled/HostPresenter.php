<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures\Doubled;

use Nette\Application\UI\Presenter;

class HostPresenter extends Presenter
{

	public function linksOfAClassWithAnAnonymousSubclass(): void
	{
		$this->link('nope!');
	}

	public static function anonymous(): self
	{
		return new class extends HostPresenter {

		};
	}

}
