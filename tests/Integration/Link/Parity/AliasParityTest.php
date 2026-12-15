<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use LogicException;
use Nette\Application\IPresenter;
use Nette\Application\IPresenterFactory;
use Nette\Application\LinkGenerator;
use Nette\Application\Routers\SimpleRouter;
use Nette\Application\UI\InvalidLinkException;
use Nette\Http\UrlScript;
use Nette\InvalidStateException;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\SourcePresenter;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\TargetPresenter;

/**
 * `@alias` destinations of nette/application 3.2 (PresenterFactory::setAliases()); 3.1 reads them as an action name.
 */
final class AliasParityTest extends LinkParityTestCase
{

	public function testAliasIsAnActionNameIn31(): void
	{
		self::requireApplication('<3.2');
		self::assertSame(
			'ok: /?action=%40home&presenter=Source',
			self::outcome(fn () => $this->source()->link('@home')),
		);
	}

	public function testAliasResolvesToAnAbsoluteDestination(): void
	{
		self::requireApplication('>=3.2');
		$factory = $this->presenterFactory();
		$factory->setAliases(['home' => 'Target:show', 'admin' => 'Admin:Users:']);
		$source = $this->current(new SourcePresenter(), 'Source', [], $factory);

		self::assertSame(
			'ok: /?id=1&action=show&presenter=Target',
			self::outcome(static fn () => $source->link('@home', [1])),
		);
		self::assertSame(
			InvalidLinkException::class . ': Missing parameter $id required by TargetPresenter::actionShow()',
			self::outcome(static fn () => $source->link('@home')),
		);
		self::assertSame(
			'ok: /?action=default&presenter=Admin%3AUsers',
			self::outcome(static fn () => $source->link('@admin')),
		);
		self::assertSame(
			'ok: http://localhost/?id=1&action=show&presenter=Target#x',
			self::outcome(static fn () => $source->link('//@home#x', [1])),
		);
		self::assertSame(
			InvalidLinkException::class . ": Unknown signal '@home', missing handler SourcePresenter::handle@home()",
			self::outcome(static fn () => $source->link('@home!')),
		);
		self::assertSame(
			'ok: http://localhost/?id=1&action=show&presenter=Target',
			self::outcome(fn () => $this->linkGenerator($factory)->link('@home', [1])),
		);
	}

	public function testAnUnknownAliasThrowsWhateverTheInvalidLinkMode(): void
	{
		self::requireApplication('>=3.2');
		self::assertSame(
			InvalidStateException::class . ": Link alias 'home' was not found.",
			self::outcome(fn () => $this->source([], 0)->link('@home')),
		);
	}

	public function testAliasNeedsThePresenterFactoryClass(): void
	{
		self::requireApplication('>=3.2');
		$factory = new class implements IPresenterFactory {

			public function getPresenterClass(string &$name): string
			{
				return TargetPresenter::class;
			}

			public function createPresenter(string $name): IPresenter
			{
				throw new LogicException('not created');
			}

		};
		$generator = new LinkGenerator(new SimpleRouter(), new UrlScript('http://localhost/'), $factory);

		self::assertSame(
			LogicException::class . ': Link aliasing requires PresenterFactory service.',
			self::outcome(static fn () => $generator->link('@home', [1])),
		);
	}

}
