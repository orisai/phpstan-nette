<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use LogicException;
use Nette\Application\LinkGenerator;
use Nette\Application\Routers\SimpleRouter;
use Nette\Application\UI\InvalidLinkException;
use Nette\Http\UrlScript;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;

/**
 * LinkGenerator::link(): the destinations it accepts without a current presenter, always as an absolute URL.
 */
final class LinkGeneratorParityTest extends LinkParityTestCase
{

	public function testPresenterAndAction(): void
	{
		$generator = $this->linkGenerator();
		self::assertSame(
			'ok: http://localhost/?id=1&action=show&presenter=Target',
			self::outcome(static fn () => $generator->link('Target:show', [1])),
		);
		self::assertSame(
			'ok: http://localhost/?action=default&presenter=Admin%3AUsers',
			self::outcome(static fn () => $generator->link('Admin:Users:')),
		);
		self::assertSame(
			'ok: http://localhost/?id=1&action=show&presenter=Target#f',
			self::outcome(static fn () => $generator->link('Target:show#f', [1])),
		);
		self::assertSame(
			'ok: https://example.com/app/?id=1&action=show&presenter=Target',
			self::outcome(
				static fn () => $generator->withReferenceUrl('https://example.com/app/')->link('Target:show', [1]),
			),
		);
	}

	public function testDestinationsBeyondPresenterAndAction(): void
	{
		$generator = $this->linkGenerator();
		$from32 = InstalledVersionsGuard::satisfies('nette/application', '>=3.2');

		self::assertSame(
			$from32
				? 'ok: http://localhost/?id=1&action=show&presenter=Target'
				: InvalidLinkException::class . ": Presenter name must be alphanumeric string, ':Target' is invalid.",
			self::outcome(static fn () => $generator->link(':Target:show', [1])),
		);
		self::assertSame(
			$from32
				? 'ok: http://localhost/?id=1&action=show&presenter=Target'
				: InvalidLinkException::class . ": Invalid link destination '//Target:show'.",
			self::outcome(static fn () => $generator->link('//Target:show', [1])),
		);
		self::assertSame(
			$from32
				? 'ok: http://localhost/?id=4&action=show&presenter=Target'
				: InvalidLinkException::class . ": Invalid link destination 'Target:show?id=4'.",
			self::withNotices(static fn () => $generator->link('Target:show?id=4'))[0],
		);
		self::assertSame(
			$from32
				? LogicException::class . ": Presenter must be specified in 'Target'."
				: InvalidLinkException::class . ": Invalid link destination 'Target'.",
			self::outcome(static fn () => $generator->link('Target')),
		);
		self::assertSame(
			$from32
				? LogicException::class . ": Presenter must be specified in 'this'."
				: InvalidLinkException::class . ": Invalid link destination 'this'.",
			self::outcome(static fn () => $generator->link('this')),
		);
		self::assertSame(
			$from32
				? InvalidLinkException::class . ": Signal 'click!' requires component context."
				: InvalidLinkException::class . ": Invalid link destination 'click!'.",
			self::outcome(static fn () => $generator->link('click!')),
		);
	}

	public function testArgumentsAreCheckedAsByAPresenter(): void
	{
		$generator = $this->linkGenerator();
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $id required by TargetPresenter::actionShow()',
			self::outcome(static fn () => $generator->link('Target:show')),
		);
		self::assertSame(
			InvalidLinkException::class . ': Passed more parameters than method TargetPresenter::actionShow() expects.',
			self::outcome(static fn () => $generator->link('Target:show', [1, 2])),
		);
		self::assertSame(
			InvalidLinkException::class . ': Argument $id passed to TargetPresenter::actionShow() must be int, string given.',
			self::outcome(static fn () => $generator->link('Target:show', ['abc'])),
		);
	}

	public function testPersistentParametersAreNotChecked(): void
	{
		self::assertSame(
			'ok: http://localhost/?limit=abc&action=default&presenter=PersistentTarget',
			self::withNotices(fn () => $this->linkGenerator()->link('PersistentTarget:', ['limit' => 'abc']))[0],
		);
	}

	public function testNothingIsCheckedWithoutAPresenterFactory(): void
	{
		$generator = new LinkGenerator(new SimpleRouter(), new UrlScript('http://localhost/'));

		self::assertSame(
			'ok: http://localhost/?0=1&1=2&action=show&presenter=Missing',
			self::outcome(static fn () => $generator->link('Missing:show', [1, 2])),
		);
	}

}
