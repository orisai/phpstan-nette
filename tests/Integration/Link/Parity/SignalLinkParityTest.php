<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use Nette\Application\UI\InvalidLinkException;
use Nette\InvalidArgumentException;
use Nette\MemberAccessException;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\ProbeControl;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;

/**
 * Signal links: `!` on a presenter, every destination of a control, subcomponent paths and what is left unchecked.
 */
final class SignalLinkParityTest extends LinkParityTestCase
{

	public function testSignalOfThePresenter(): void
	{
		$source = $this->source();
		self::assertSame(
			'ok: /?n=1&action=default&do=click&presenter=Source',
			self::outcome(static fn () => $source->link('click!', [1])),
		);
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $n required by SourcePresenter::handleClick()',
			self::outcome(static fn () => $source->link('click!')),
		);
		self::assertSame(
			InvalidLinkException::class . ": Unknown signal 'nope', missing handler SourcePresenter::handlenope()",
			self::outcome(static fn () => $source->link('nope!')),
		);
	}

	public function testThisSignalTakesNoPositionalArguments(): void
	{
		$source = $this->source();
		self::assertSame('ok: /?action=default&presenter=Source', self::outcome(static fn () => $source->link('this!')));
		self::assertSame(
			InvalidLinkException::class . ": Unable to pass parameters to 'this!' signal.",
			self::outcome(static fn () => $source->link('this!', [1])),
		);
	}

	public function testSignalOfASubcomponentByPath(): void
	{
		ProbeControl::$created = [];
		$source = $this->source();
		self::assertSame(
			'ok: /?probe-id=1&action=default&do=probe-toggle&presenter=Source',
			self::outcome(static fn () => $source->link('probe:toggle!', [1])),
		);
		// The link creates the component through its factory.
		self::assertSame(['probe'], ProbeControl::$created);
		self::assertSame(
			'ok: /?probe-inner-mode=x&action=default&do=probe-inner-deep&presenter=Source',
			self::outcome(static fn () => $source->link('probe:inner:deep!', ['x'])),
		);
		self::assertSame(
			InvalidLinkException::class . ": Unknown signal 'nope', missing handler ProbeControl::handlenope()",
			self::outcome(static fn () => $source->link('probe:nope!')),
		);
	}

	public function testSignalNameWithASeparatorIsNotChecked(): void
	{
		self::assertSame(
			'ok: /?action=default&do=probe-nope&presenter=Source',
			self::outcome(fn () => $this->source()->link('probe-nope!')),
		);
	}

	public function testAMissingComponentThrowsWhateverTheInvalidLinkMode(): void
	{
		$source = $this->source();
		self::assertSame(
			InvalidArgumentException::class . ": Component with name 'missing' does not exist.",
			self::outcome(static fn () => $source->link('missing:x!')),
		);
		// A signal cannot name another presenter: the part before the signal is a component.
		self::assertSame(
			InvalidArgumentException::class . ": Component with name 'Target' does not exist.",
			self::outcome(static fn () => $source->link('Target:show!')),
		);
	}

	public function testAComponentOutsideTheUiLayerIsRefused(): void
	{
		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/application', '>=3.2')
				? InvalidLinkException::class . ": Component 'form' in '' is not Nette\Application\UI\Component."
				: MemberAccessException::class . ': Call to undefined method Nette\Application\UI\Form::formatSignalMethod().',
			self::outcome(fn () => $this->source()->link('form:x!')),
		);
	}

	public function testEveryDestinationOfAControlIsASignal(): void
	{
		$control = $this->source()->getComponent('probe');
		self::assertInstanceOf(ProbeControl::class, $control);

		self::assertSame(
			'ok: /?probe-id=1&action=default&do=probe-toggle&presenter=Source',
			self::outcome(static fn () => $control->link('toggle', [1])),
		);
		self::assertSame(
			'ok: /?probe-id=1&action=default&do=probe-toggle&presenter=Source',
			self::outcome(static fn () => $control->link('toggle!', [1])),
		);
		self::assertSame('ok: /?action=default&presenter=Source', self::outcome(static fn () => $control->link('this')));
		self::assertSame(
			'ok: /?probe-inner-mode=x&action=default&do=probe-inner-deep&presenter=Source',
			self::outcome(static fn () => $control->link('inner:deep', ['x'])),
		);
		self::assertSame(
			InvalidLinkException::class . ": Unknown signal 'nope', missing handler ProbeControl::handlenope()",
			self::outcome(static fn () => $control->link('nope')),
		);
		// A control cannot link to a presenter: the presenter part is a component path.
		self::assertSame(
			InvalidArgumentException::class . ": Component with name 'Target' does not exist.",
			self::outcome(static fn () => $control->link('Target:show', [1])),
		);
		self::assertSame(
			InvalidArgumentException::class . ": Component name must be non-empty alphanumeric string, '' given.",
			self::outcome(static fn () => $control->link(':Target:show', [1])),
		);
		self::assertSame(
			'ok: /?id=1&action=show&presenter=Target',
			self::outcome(static fn () => $control->getPresenter()->link('Target:show', [1])),
		);
	}

}
