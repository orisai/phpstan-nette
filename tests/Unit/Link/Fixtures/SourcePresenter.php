<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link\Fixtures;

use Nette\Application\UI\Presenter;

final class SourcePresenter extends Presenter
{

	/**
	 * @param array<string, mixed> $unknown
	 * @param list<mixed> $spread
	 */
	public function actionDefault(string $dynamic, bool $flag, array $unknown, array $spread, ?int $maybe): void
	{
		$this->link('Target:show', 1);
		$this->link('Target:show');
		$this->link('Target:show', 'abc');
		$this->link('Target:show', 1, 2);
		$this->link('Target:show', ['id' => 1, 'extra' => 2]);
		$this->link('Missing:show');
		$this->link('Abstract:');
		$this->link('Widget:');
		$this->link('nope!');
		$this->link('click!', 1);
		$this->link('click!');
		$this->link('Target:list', 5);
		$this->link('Target:nowhere', 5);
		$this->link('Target:nowhere', ['x' => 1]);
		$this->link('Target:edit', ['id' => 1, 'mode' => 'short', 'lang' => 'cs']);
		$this->link($dynamic);
		$this->link(':probe:x!');
		$this->link('@nope');
		$this->link('@home');
		$this->link('Target:show', ...$spread);
		$this->link('Target:show', $unknown);
		$this->link($flag ? 'Target:show' : 'Missing:show', 1);
		$this->link('this');
		$this->link('Target:show?id=1');
		$this->link('Target:optional', 'x');
		$this->link('Target:show', $maybe);
		$this->link('Target:locale');
		$this->link('Target:show', null);
		$this->lazyLink('Target:show');
		$this->isLinkCurrent('Target:show');
		$this->canonicalize('Target:show');
		$this->isLinkCurrent('Target:show', 'abc');
	}

	public function actionRedirect(): void
	{
		$this->redirect('Target:show');
	}

	public function actionForward(): void
	{
		$this->forward('Target:show');
	}

	public function actionRedirectPermanent(): void
	{
		$this->redirectPermanent('Target:show', ['id' => 'abc']);
	}

	/**
	 * @param numeric-string $numeric
	 */
	public function actionTypes(string $text, string $numeric, float $float, int $int, bool $flag): void
	{
		$this->link('Target:show', $text);
		$this->link('Target:show', $numeric);
		$this->link('Target:show', $float);
		$this->link('Target:show', $flag);
		$this->link('Target:show', '05');
		$this->link('Target:show', $int);
	}

	public function handleClick(int $n): void
	{
	}

}
