<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use Latte\Engine;
use Nette\Application\BadRequestException;
use Nette\Application\Request;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Application\Routers\SimpleRouter;
use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\Application\UI\Template;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Nette\Http;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\ExportPresenter;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\GuardedPresenter;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\PagePresenter;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\RedirectPresenter;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\PagesModule\ViewPresenter;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\Latte3\UiLatteFactory;
use Tests\OriPhpstan\Nette\Toolkit\PresenterFactory;
use Throwable;
use function get_class;
use function realpath;

/**
 * nette/application makes a link to any action; the request of an action without its methods renders the template
 * formatTemplateFiles() lists for it, else what a step of the lifecycle sends, else ends with an error 404.
 */
final class ActionPageParityTest extends LinkParityTestCase
{

	private const TEMPLATES = __DIR__ . '/Fixtures/PagesModule/templates';

	public function testALinkToAnActionWithoutAPageIsMade(): void
	{
		self::assertSame(
			'ok: http://localhost/?action=missing&presenter=Pages%3APage',
			self::outcome(fn () => $this->linkGenerator()->link('Pages:Page:missing')),
		);
	}

	public function testAnActionWithoutMethodsAndTemplateIsNotFound(): void
	{
		self::assertSame('404', $this->page(new PagePresenter(), 'Page', 'missing'));
		self::assertSame('404', $this->page(new PagePresenter(), 'Page', 'default'));
	}

	public function testATemplateAloneMakesThePage(): void
	{
		self::assertSame(
			'template: ' . realpath(self::TEMPLATES . '/Page/shown.latte'),
			$this->page(new PagePresenter(), 'Page', 'shown'),
		);
	}

	public function testAMethodWithoutTemplateIsNotFoundEither(): void
	{
		self::assertSame('404', $this->page(new PagePresenter(), 'Page', 'withAction'));
		self::assertSame('404', $this->page(new PagePresenter(), 'Page', 'withRender'));
	}

	public function testAStepSendingAResponseMakesThePage(): void
	{
		self::assertSame(JsonResponse::class, $this->page(new ExportPresenter(), 'Export', 'export'));
		self::assertSame('404', $this->page(new ExportPresenter(), 'Export', 'other'));
	}

	public function testAViewSetInStartupMakesThePageOfEveryAction(): void
	{
		self::assertSame(
			'template: ' . realpath(self::TEMPLATES . '/View/shown.latte'),
			$this->page(new ViewPresenter(), 'View', 'missing'),
		);
	}

	public function testARedirectOfSomeRequestsLeavesTheOthersNotFound(): void
	{
		self::assertSame(
			RedirectResponse::class,
			$this->page(new GuardedPresenter(), 'Guarded', 'missing', ['guest' => 1]),
		);
		self::assertSame('404', $this->page(new GuardedPresenter(), 'Guarded', 'missing'));
	}

	public function testARedirectOfEveryRequestMakesThePage(): void
	{
		self::assertSame(RedirectResponse::class, $this->page(new RedirectPresenter(), 'Redirect', 'missing'));
	}

	/**
	 * The response of a request of the action: the file of a template, the class of another response, or the code of
	 * the error.
	 *
	 * @param array<string, mixed> $params
	 */
	private function page(Presenter $presenter, string $name, string $action, array $params = []): string
	{
		$presenter->autoCanonicalize = false;
		PresenterFactory::inject(
			$presenter,
			new Http\Request(new Http\UrlScript('http://localhost/')),
			new TemplateFactory(self::latteFactory()),
			$this->presenterFactory(),
			new SimpleRouter(),
		);
		$params['action'] = $action;
		try {
			$response = $presenter->run(new Request('Pages:' . $name, 'GET', $params));
		} catch (BadRequestException $e) {
			return (string) $e->getCode();
		} catch (Throwable $e) {
			return get_class($e) . ': ' . $e->getMessage();
		}

		if ($response instanceof TextResponse) {
			$template = $response->getSource();
			self::assertInstanceOf(Template::class, $template);

			return 'template: ' . realpath((string) $template->getFile());
		}

		return get_class($response);
	}

	private static function latteFactory(): LatteFactory
	{
		if (InstalledVersionsGuard::latteMajor() >= 3) {
			return new UiLatteFactory();
		}

		return new class implements LatteFactory {

			public function create(?Control $control = null): Engine
			{
				return new Engine();
			}

		};
	}

}
