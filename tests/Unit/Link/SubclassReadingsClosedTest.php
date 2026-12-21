<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Link;

use Nette\Application\UI\Presenter;

final class SubclassReadingsClosedTest extends SubclassReadingsCase
{

	private const POSSIBLY = 'Not every destination, linking class or container the link may have reads it so.';

	public function testAnAbstractClassLinksAsEachOfItsConcreteSubclasses(): void
	{
		$tip = 'Closed project: an object of ' . self::NS . 'BasePresenter is one of ' . self::NS . 'AdminPresenter, '
			. self::NS . 'FrontPresenter.';
		$this->analyse([self::FIXTURES . '/BasePresenter.php'], [
			[self::signalNotFound('nope', 'FrontPresenter'), 13, $tip],
			[self::signalNotFound('nope', 'AdminPresenter'), 13, $tip],
			[self::signPresenterNotFound('Sign:in'), 14, $tip],
			[self::signPresenterNotFound(':Sub:Sign:in'), 16],
		]);
	}

	public function testAnExtendedClassLinksAsItselfAndEachOfItsConcreteSubclasses(): void
	{
		$tip = 'Closed project: an object of ' . self::NS . 'FrontPresenter is one of ' . self::NS . 'AdminPresenter, '
			. self::NS . 'FrontPresenter.';
		$this->analyse([self::FIXTURES . '/FrontPresenter.php'], [
			[self::signalNotFound('remove', 'FrontPresenter'), 14, '• ' . self::POSSIBLY . "\n• " . $tip],
		]);
	}

	public function testALinkOfAPresenterOutsideTheProjectIsReportedAsNotChecked(): void
	{
		$this->analyse([self::FIXTURES . '/MenuControl.php'], [
			[self::opaque('Sign:in', Presenter::class), 12, self::absolute(self::outsideTip())],
			[self::signPresenterNotFound(':Sub:Sign:in'), 13],
		]);
	}

	public function testAnAbstractClassNothingExtendsLinksNothing(): void
	{
		$this->analyse([self::FIXTURES . '/LonePresenter.php'], []);
	}

	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/subclass-readings-closed.neon'];
	}

}
