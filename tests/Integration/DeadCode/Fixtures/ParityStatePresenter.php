<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\DeadCode\Fixtures;

use Nette\Application\Attributes\Persistent;
use Nette\Application\UI\Presenter;

/** Every spelling of a persistent parameter and its look-alikes. */
final class ParityStatePresenter extends Presenter
{

	/** @persistent */
	public $plain;

	/** @persistent(x) */
	public $argument;

	/**@persistent*/
	public $tight;

	/** @var int @persistent */
	public int $inline;

	/** @persistentish */
	public $lookalike;

	/** @see persistent */
	public $mentioned;

	#[Persistent]
	public $attributed;

	public $none;

}
