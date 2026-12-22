<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteLink;

use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\ExportPresenter;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\GuardedPresenter;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\PagePresenter;
use Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures\DecidedActionPresenter;
use Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures\ForbiddingPresenter;
use Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures\LoneOpenPresenter;
use Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures\OtherParameterPresenter;
use Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures\PassedOtherParametersPresenter;
use Tests\OriPhpstan\Nette\Unit\LatteLink\Fixtures\SelfLinkPresenter;

final class ActionNotFoundRuleTest extends ActionNotFoundRuleTestCase
{

	public function testLinksOfAnotherPresenter(): void
	{
		$page = PagePresenter::class;
		$this->analyse([self::FIXTURES . '/ActionLinks.php'], [
			[self::message('Pages:Page:missing', 'missing', $page), 12, self::TIP],
			[self::message('Pages:Page:', 'default', $page), 13, self::TIP],
			[self::message('Pages:Export:other', 'other', ExportPresenter::class), 18, self::TIP],
			[self::message('Pages:Guarded:missing', 'missing', GuardedPresenter::class), 20, self::TIP],
			[self::message('Pages:Page:missing', 'missing', $page), 25, self::TIP],
			[
				"Link destination 'Pages:Page:missing' passes positional arguments, "
				. "but $page has neither actionMissing() nor renderMissing() to take them.",
				25,
			],
			[self::message('Own:Forbidding:missing', 'missing', ForbiddingPresenter::class), 27, self::TIP],
		]);
	}

	public function testLinksOfTheLinkingPresenter(): void
	{
		$this->analyse([self::FIXTURES . '/SelfLinkPresenter.php'], [
			[self::message('missing', 'missing', SelfLinkPresenter::class), 12, self::TIP],
		]);
	}

	public function testAPresenterWithoutANameIsNotJudged(): void
	{
		$this->analyse([self::FIXTURES . '/Unmapped/UnmappedPresenter.php'], []);
	}

	public function testWithoutAMappingNothingIsReported(): void
	{
		$this->loader = null;
		$this->analyse([self::FIXTURES . '/SelfLinkPresenter.php'], []);
	}

	public function testWithoutAnswersOfPagesNothingIsReported(): void
	{
		$this->withPages = false;
		$this->analyse([self::FIXTURES . '/SelfLinkPresenter.php'], []);
	}

	public function testAPresenterReadingTheActionIsNotJudged(): void
	{
		$this->analyse([self::FIXTURES . '/ActionReadLinks.php'], [
			[self::message('Own:OtherParameter:export', 'export', OtherParameterPresenter::class), 17, self::TIP],
			[
				self::message('Own:PassedOtherParameters:export', 'export', PassedOtherParametersPresenter::class),
				20,
				self::TIP,
			],
			[self::message('Own:DecidedAction:export', 'export', DecidedActionPresenter::class), 21, self::TIP],
		]);
	}

	public function testAPresenterWithSubclassesIsNotJudged(): void
	{
		$this->analyse([self::FIXTURES . '/OpenLinks.php'], [
			[self::message('Own:LoneOpen:missing', 'missing', LoneOpenPresenter::class), 13, self::TIP],
		]);
	}

	public static function getAdditionalConfigFiles(): array
	{
		return [__DIR__ . '/action-pages.neon'];
	}

}
