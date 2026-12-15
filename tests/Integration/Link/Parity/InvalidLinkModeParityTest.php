<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use Nette\Application\UI\InvalidLinkException;
use Nette\Application\UI\Link;
use Nette\Application\UI\Presenter;
use Nette\InvalidArgumentException;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\SourcePresenter;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;

/**
 * What an invalid link does: link() hands an InvalidLinkException to the presenter's invalidLinkMode, the other entry
 * points throw it or swallow it, and an exception of another class always escapes.
 */
final class InvalidLinkModeParityTest extends LinkParityTestCase
{

	private const MESSAGE = "Cannot load presenter 'Missing', class 'MissingPresenter' was not found.";

	private const NOTICE = "512: Invalid link: Cannot load presenter 'Missing', class 'MissingPresenter' was not found.";

	public function testModes(): void
	{
		self::assertSame(['ok: #', []], $this->linkInMode(Presenter::InvalidLinkSilent));
		self::assertSame(['ok: #', [self::NOTICE]], $this->linkInMode(Presenter::InvalidLinkWarning));
		self::assertSame(['ok: #error: ' . self::MESSAGE, []], $this->linkInMode(Presenter::InvalidLinkTextual));
		self::assertSame(
			['ok: #error: ' . self::MESSAGE, [self::NOTICE]],
			$this->linkInMode(Presenter::InvalidLinkWarning | Presenter::InvalidLinkTextual),
		);
		self::assertSame([InvalidLinkException::class . ': ' . self::MESSAGE, []], $this->linkInMode(Presenter::InvalidLinkException));
	}

	public function testDefaultModeOfAPresenterCreatedOutsideTheContainer(): void
	{
		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/application', '>=3.2') ? Presenter::InvalidLinkSilent : null,
			(new SourcePresenter())->invalidLinkMode,
		);
	}

	public function testOtherExceptionsEscapeEveryMode(): void
	{
		self::assertSame(
			InvalidArgumentException::class . ": Component with name 'missing' does not exist.",
			self::outcome(fn () => $this->source([], Presenter::InvalidLinkSilent)->link('missing:x!')),
		);
	}

	public function testOtherEntryPoints(): void
	{
		$source = $this->source([], Presenter::InvalidLinkSilent);
		$thrown = InvalidLinkException::class . ': ' . self::MESSAGE;

		self::assertSame($thrown, self::outcome(static fn () => $source->redirect('Missing:')));
		self::assertSame($thrown, self::outcome(static fn () => $source->redirectPermanent('Missing:')));
		self::assertSame($thrown, self::outcome(static fn () => $source->forward('Missing:')));
		self::assertSame($thrown, self::outcome(static fn () => $source->isLinkCurrent('Missing:')));
		// A lazy link is made when it is printed, through link().
		self::assertSame('ok: #', self::outcome(static fn () => $source->lazyLink('Missing:')));
		self::assertInstanceOf(Link::class, $source->lazyLink('Missing:'));
	}

	public function testIsLinkCurrentChecksNoMissingArgument(): void
	{
		$source = $this->source();
		self::assertSame('ok: false', self::outcome(static fn () => $source->isLinkCurrent('edit') ? 'true' : 'false'));
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $id required by SourcePresenter::actionEdit()',
			self::outcome(static fn () => $source->link('edit')),
		);
	}

	public function testDeprecationNoticeOnlyInAModeOtherThanSilent(): void
	{
		$notice = "16384: Link to deprecated action 'Target:old' from 'Source:default'.";

		self::assertSame(
			['ok: /?action=old&presenter=Target', []],
			self::withNotices(fn () => $this->source([], Presenter::InvalidLinkSilent)->link('Target:old')),
		);
		self::assertSame(
			[
				'ok: /?action=old&presenter=Target',
				InstalledVersionsGuard::satisfies('nette/application', '>=3.3')
					? [
						'16384: Annotation @deprecated is deprecated, use #[Nette\Application\Attributes\Deprecated] (used in TargetPresenter::actionOld())',
						$notice,
					]
					: [$notice],
			],
			self::withNotices(fn () => $this->source([], Presenter::InvalidLinkWarning)->link('Target:old')),
		);
	}

	/**
	 * @return array{string, list<string>}
	 */
	private function linkInMode(int $mode): array
	{
		$source = $this->source([], $mode);

		return self::withNotices(static fn () => $source->link('Missing:'));
	}

}
