<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;

final class AccessorsThatNeverThrow
{

	public function aPresenterAnswersItself(Presenter $presenter): string
	{
		return $presenter->link('this');
	}

	public function anotherMethodOfTheName(NamesakeOfAnAccessor $response): void
	{
		$response->redirect('/');
	}

	public function theSpellingAnsweringNull(Control $control): bool
	{
		return $control->getPresenter(false) !== null;
	}

}

final class NamesakeOfAnAccessor
{

	public function redirect(string $url): void
	{
	}

}
