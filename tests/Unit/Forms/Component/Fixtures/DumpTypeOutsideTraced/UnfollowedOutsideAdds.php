<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeOutsideTraced;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use function PHPStan\dumpType;

// A method adding to the form of a component the trace follows and to one of a component it does not: every class the
// second may be of has an open form.
abstract class UnfollowedBase extends Control
{

	protected function createComponentAsked(): Form
	{
		$form = new Form();
		$form->addText('own');

		return $form;
	}

}

final class UnfollowedKnown extends UnfollowedBase
{

	public function read(): void
	{
		dumpType($this['asked']); // => Nette\Application\UI\Form{own: string, late?: string}
	}

}

final class UnfollowedEither extends UnfollowedBase
{

	public function read(): void
	{
		dumpType($this['asked']); // => Nette\Application\UI\Form{own: string, …+unknown(external_mutation_unmodelled)}
	}

}

final class UnfollowedOr extends UnfollowedBase
{

	public function read(): void
	{
		dumpType($this['asked']); // => Nette\Application\UI\Form{own: string, …+unknown(external_mutation_unmodelled)}
	}

}

final class UnfollowedNever extends UnfollowedBase
{

	public function read(): void
	{
		dumpType($this['asked']); // => Nette\Application\UI\Form{own: string}
	}

}


final class UnfollowedPresenter extends Presenter
{

	private bool $first = false;

	protected function createComponentKnown(): UnfollowedKnown
	{
		return new UnfollowedKnown();
	}

	protected function createComponentNever(): UnfollowedNever
	{
		return new UnfollowedNever();
	}

	/** @return UnfollowedEither|UnfollowedOr */
	protected function createComponentTwo(): Control
	{
		return $this->first ? new UnfollowedEither() : new UnfollowedOr();
	}

	public function actionDefault(): void
	{
		$this['known']['asked']->addText('late');
		$this['two']['asked']->addText('late');
		$this['never']['asked']->getValues();
	}

}
