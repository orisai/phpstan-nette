<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;

/**
 * Methods that throw on a detached component because they call getPresenter() or getUniqueId(); a presenter answers
 * those itself, so its own calls are silent.
 */
final class ThroughAccessorRuleFixture extends Control
{

	private function everyMethodThrowingThroughAnAccessor(): void
	{
		$control = new self();
		$control->link('this');
		$control->isLinkCurrent('this');
		$control->getParameterId('x');
		$control->flashMessage('Saved');
		$control->getSnippetId('x');
		$control->lazyLink('this');
	}

	private function aRedirect(): void
	{
		(new self())->redirect('this');
	}

	private function aPermanentRedirect(): void
	{
		(new self())->redirectPermanent('this');
	}

	private function aPresenterAnswersItself(Presenter $presenter): void
	{
		$presenter->link('this');
		$presenter->flashMessage('Saved');
	}

}
