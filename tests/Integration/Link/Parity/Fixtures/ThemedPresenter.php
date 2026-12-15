<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures;

use Nette\Application\UI\Presenter;

/** The common ancestor whose persistent parameter its subclasses share. */
abstract class ThemedPresenter extends Presenter
{

	/** @persistent */
	public $theme = 'light';

}
