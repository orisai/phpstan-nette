<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use Nette\Application\UI\InvalidLinkException;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\AdminModule\DashPresenter;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;

/**
 * The destination grammar of Presenter::link(): what each spelling resolves to, on the presenter Source of the root
 * module and the presenter Admin:Dash.
 */
final class DestinationParityTest extends LinkParityTestCase
{

	public function testActionOfTheCurrentPresenter(): void
	{
		$source = $this->source();

		self::assertSame(
			'ok: /?id=3&action=edit&presenter=Source',
			self::outcome(static fn () => $source->link('edit', [3])),
		);
		self::assertSame(
			'ok: /?action=default&presenter=Source',
			self::outcome(static fn () => $source->link('default')),
		);
		// A name without a colon is an action of the current presenter, never a presenter.
		self::assertSame(
			'ok: /?action=Target&presenter=Source',
			self::outcome(static fn () => $source->link('Target')),
		);
	}

	public function testActionNamesAreNotCheckedAgainstTheRuntimeGrammar(): void
	{
		self::assertSame(
			'ok: /?action=foo-bar&presenter=Target',
			self::outcome(fn () => $this->source()->link('Target:foo-bar')),
		);
	}

	public function testPresenterNamesAreRelativeToTheCurrentModule(): void
	{
		$source = $this->source();
		self::assertSame(
			'ok: /?id=1&action=show&presenter=Target',
			self::outcome(static fn () => $source->link('Target:show', [1])),
		);
		self::assertSame(
			'ok: /?id=1&action=show&presenter=Target',
			self::outcome(static fn () => $source->link(':Target:show', [1])),
		);
		self::assertSame(
			'ok: /?action=default&presenter=Admin%3AUsers',
			self::outcome(static fn () => $source->link('Admin:Users:')),
		);

		$dash = $this->current(new DashPresenter(), 'Admin:Dash');
		self::assertSame(
			'ok: /?action=default&presenter=Admin%3AUsers',
			self::outcome(static fn () => $dash->link('Users:')),
		);
		self::assertSame(
			InvalidLinkException::class . ": Cannot load presenter 'Admin:Target', class 'AdminModule\TargetPresenter' was not found.",
			self::outcome(static fn () => $dash->link('Target:show', [1])),
		);
		self::assertSame(
			InvalidLinkException::class
				. ": Cannot load presenter 'Admin:Admin:Users', class 'AdminModule\AdminModule\UsersPresenter' was not found.",
			self::outcome(static fn () => $dash->link('Admin:Users:')),
		);
		self::assertSame(
			'ok: /?id=1&action=show&presenter=Target',
			self::outcome(static fn () => $dash->link(':Target:show', [1])),
		);
		self::assertSame(
			'ok: /?action=default&presenter=Admin%3AUsers',
			self::outcome(static fn () => $dash->link(':Admin:Users:')),
		);
	}

	public function testAnEmptyActionIsTheDefaultOne(): void
	{
		self::assertSame(
			'ok: /?action=default&presenter=Target',
			self::outcome(fn () => $this->source()->link('Target:')),
		);
	}

	public function testThisKeepsTheCurrentActionAndItsParameters(): void
	{
		$source = $this->source();
		self::assertSame('ok: /?action=default&presenter=Source', self::outcome(static fn () => $source->link('this')));
		self::assertSame(
			'ok: /?x=1&action=default&presenter=Source',
			self::outcome(static fn () => $source->link('this', ['x' => 1])),
		);
	}

	public function testAbsoluteUrlAndFragment(): void
	{
		$source = $this->source();
		self::assertSame(
			'ok: http://localhost/?id=1&action=show&presenter=Target',
			self::outcome(static fn () => $source->link('//Target:show', [1])),
		);
		self::assertSame(
			'ok: /?id=1&action=show&presenter=Target#frag',
			self::outcome(static fn () => $source->link('Target:show#frag', [1])),
		);
	}

	public function testAQueryStringReplacesTheArguments(): void
	{
		[$outcome, $notices] = self::withNotices(fn () => $this->source()->link('Target:show?id=9&z=1', [1]));

		self::assertSame('ok: /?id=9&z=1&action=show&presenter=Target', $outcome);
		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/application', '>=3.3')
				? ["16384: Link format is obsolete, use arguments instead of query string in 'Target:show?id=9&z=1'."]
				: [],
			$notices,
		);
	}

	public function testHashArgumentIsTheFragmentFrom33(): void
	{
		$source = $this->source();
		$from33 = InstalledVersionsGuard::satisfies('nette/application', '>=3.3');

		self::assertSame(
			$from33 ? 'ok: /?id=1&action=show&presenter=Target#top' : 'ok: /?id=1&%23=top&action=show&presenter=Target',
			self::outcome(static fn () => $source->link('Target:show', ['id' => 1, '#' => 'top'])),
		);
		self::assertSame(
			$from33
				? InvalidLinkException::class . ": Value of '#' must be scalar, array given."
				: 'ok: /?id=1&%23%5B0%5D=1&action=show&presenter=Target',
			self::outcome(static fn () => $source->link('Target:show', ['id' => 1, '#' => [1]])),
		);
	}

	public function testInvalidDestinations(): void
	{
		$source = $this->source();
		self::assertSame(
			InvalidLinkException::class . ": Invalid destination ''.",
			self::outcome(static fn () => $source->link('')),
		);
		self::assertSame(
			InvalidLinkException::class . ": Invalid destination '!'.",
			self::outcome(static fn () => $source->link('!')),
		);
	}

	public function testTheTargetClassIsTheMappedPresenter(): void
	{
		$source = $this->source();
		self::assertSame(
			InvalidLinkException::class . ": Cannot load presenter 'Missing', class 'MissingPresenter' was not found.",
			self::outcome(static fn () => $source->link('Missing:')),
		);
		self::assertSame(
			InvalidLinkException::class . ": Cannot load presenter 'Abstract', class 'AbstractPresenter' is abstract.",
			self::outcome(static fn () => $source->link('Abstract:show', [1])),
		);
		self::assertSame(
			InvalidLinkException::class . ": Cannot load presenter 'Not', class 'NotPresenter' is not Nette\Application\IPresenter implementor.",
			self::outcome(static fn () => $source->link('Not:')),
		);
		// A presenter outside the UI layer gets its arguments unchecked.
		self::assertSame(
			'ok: /?zzz%5B0%5D=1&action=show&presenter=Plain',
			self::outcome(static fn () => $source->link('Plain:show', ['zzz' => [1]])),
		);
	}

	public function testWildcardActionInIsLinkCurrent(): void
	{
		$source = $this->source();
		self::assertTrue($source->isLinkCurrent('default'));
		self::assertTrue($source->isLinkCurrent('Source:*'));
		self::assertFalse($source->isLinkCurrent('edit'));
		self::assertFalse($source->isLinkCurrent('Target:*'));
	}

}
