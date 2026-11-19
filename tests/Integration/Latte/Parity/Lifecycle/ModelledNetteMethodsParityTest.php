<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle;

use Latte\Engine;
use Nette\Application\AbortException;
use Nette\Application\BadRequestException;
use Nette\Application\PresenterFactory;
use Nette\Application\Response;
use Nette\Application\Responses\JsonResponse;
use Nette\Application\Responses\RedirectResponse;
use Nette\Application\Responses\TextResponse;
use Nette\Application\Routers\SimpleRouter;
use Nette\Application\UI\Link;
use Nette\Application\UI\Presenter;
use Nette\Application\UI\Template;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;
use Nette\Http\Request;
use Nette\Http\Response as HttpResponse;
use Nette\Http\UrlScript;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use ReflectionMethod;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle\Fixtures\LifecycleProbePresenter;
use Throwable;
use function file_put_contents;
use function in_array;
use function ob_get_clean;
use function ob_start;
use function sort;
use function sprintf;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

/**
 * The tracing core does not follow a method NetteModel claims: what it does to the request is the model's, and what it
 * does to the renderer's template is nothing. Both are pinned here on the installed nette/application.
 */
final class ModelledNetteMethodsParityTest extends LifecycleParityTestCase
{

	public function testTheMethodsTheModelTakesAsChangingNoTemplateChangeNone(): void
	{
		$baseline = $this->sentTemplate(static function (): void {
		});
		$battered = $this->sentTemplate(static function (LifecycleProbePresenter $p): void {
			$calls = [
				static fn () => $p->link('this'),
				static fn () => $p->lazyLink('this'),
				static fn () => $p->isLinkCurrent('this'),
				static fn () => $p->getParameter('id'),
				static fn () => $p->getParameters(),
				static fn () => $p->getName(),
				static fn () => $p->getUniqueId(),
				static fn () => $p->getPresenter(),
				static fn () => $p->lookup(Presenter::class),
				static fn () => $p->getComponent('nope', false),
				static fn () => $p->getComponents(),
				static fn () => $p->redrawControl(),
				static fn () => $p->isControlInvalid(),
				static fn () => $p->isAjax(),
				static fn () => $p->getHttpRequest(),
				static fn () => $p->getRequest(),
				static fn () => $p->getAction(),
				static fn () => $p->getView(),
				static fn () => $p->getSignal(),
				static fn () => $p->getLayout(),
				static fn () => $p->getTemplate(),
				static fn () => $p->getTemplateFactory()->createTemplate($p),
				static fn () => (string) new Link($p, 'this'),
				static fn () => (new Link($p, 'this', ['a' => 1]))->isLinkCurrent(),
				static fn () => Presenter::getReflection(),
			];
			foreach ($calls as $call) {
				try {
					$call();
				} catch (Throwable $e) {
					// A call failing for want of a router or a session has still run the vendor body up to there.
				}
			}
		});

		self::assertSame(self::described($baseline), self::described($battered));
	}

	/**
	 * @return iterable<string, array{string, class-string<Response>|null}>
	 */
	public static function provideResponses(): iterable
	{
		yield 'redirectUrl' => ['redirectUrl', RedirectResponse::class];

		yield 'sendJson' => ['sendJson', JsonResponse::class];

		yield 'sendPayload' => ['sendPayload', JsonResponse::class];

		yield 'sendResponse' => ['sendResponse', TextResponse::class];

		yield 'terminate' => ['terminate', null];
	}

	/**
	 * @param class-string<Response>|null $responseClass
	 *
	 * @dataProvider provideResponses
	 */
	public function testTheResponsesTheModelAbortsWithRenderNothing(string $method, ?string $responseClass): void
	{
		self::assertTrue((new NetteModel())->models(new ReflectionMethod(Presenter::class, $method)));

		$presenter = $this->createPresenter();
		$presenter->hooks['action'] = static function (LifecycleProbePresenter $p) use ($method): void {
			if ($method === 'redirectUrl') {
				$p->redirectUrl('http://localhost/elsewhere');
			} elseif ($method === 'sendJson') {
				$p->sendJson([]);
			} elseif ($method === 'sendPayload') {
				$p->sendPayload();
			} elseif ($method === 'sendResponse') {
				$p->sendResponse(new TextResponse('plain'));
			} else {
				$p->terminate();
			}
		};

		$response = $this->runPresenter($presenter);

		self::assertFalse($this->renderMethodDispatched($presenter, 'renderProbe'));
		if ($responseClass === null) {
			self::assertNotInstanceOf(TextResponse::class, $response);
		} else {
			self::assertInstanceOf($responseClass, $response);
		}

		if ($response instanceof TextResponse) {
			self::assertNotInstanceOf(Template::class, $response->getSource());
		}
	}

	// detectedCsrf() redirects to the current link, or fails the request when there is none to make.
	public function testDetectedCsrfRedirectsAndRendersNothing(): void
	{
		self::assertTrue((new NetteModel())->models(new ReflectionMethod(Presenter::class, 'detectedCsrf')));

		$factory = new PresenterFactory();
		$factory->setMapping(
			['*' => 'Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle\Fixtures\*ProbePresenter'],
		);
		$presenter = $this->createPresenter($factory, new SimpleRouter());

		$presenter->hooks['action'] = static function (LifecycleProbePresenter $p): void {
			$p->detectedCsrf();
		};

		self::assertInstanceOf(RedirectResponse::class, $this->runPresenter($presenter));
		self::assertFalse($this->renderMethodDispatched($presenter, 'renderProbe'));
	}

	// canonicalize() redirects a request whose URL is not the canonical one, lastModified() of a request without a condition lets it
	// run on: each of these may end the request or not, and the model takes both.
	public function testCallsThatMayRespondDoOrDoNot(): void
	{
		$factory = new PresenterFactory();
		$factory->setMapping(
			['*' => 'Tests\\OriPhpstan\\Nette\\Integration\\Latte\\Parity\\Lifecycle\\Fixtures\\*ProbePresenter'],
		);

		$canonical = $this->createPresenter($factory, new SimpleRouter());
		$canonical->hooks['action'] = static function (LifecycleProbePresenter $p): void {
			$p->canonicalize();
		};
		self::assertInstanceOf(RedirectResponse::class, $this->runPresenter($canonical));

		$modified = $this->createPresenter($factory, new SimpleRouter());
		$modified->hooks['action'] = static function (LifecycleProbePresenter $p): void {
			$p->lastModified(1);
		};
		$this->runPresenter($modified);
		self::assertTrue($this->renderMethodDispatched($modified, 'renderProbe'));
	}

	public function testErrorThrows(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['action'] = static function (LifecycleProbePresenter $p): void {
			$p->error();
		};

		$this->expectException(BadRequestException::class);
		$this->runPresenter($presenter);
	}

	public function testSendTemplateAbortsWithTheTemplateItIsGiven(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['action'] = static function (LifecycleProbePresenter $p): void {
			$p->sendTemplate();
		};
		$response = $this->runPresenter($presenter);

		self::assertFalse($this->renderMethodDispatched($presenter, 'renderProbe'));
		self::assertInstanceOf(TextResponse::class, $response);
		self::assertSame($presenter->getTemplate(), $response->getSource());

		$other = $this->createPresenter();
		$other->hooks['action'] = static function (LifecycleProbePresenter $p): void {
			$template = $p->getTemplate();
			$p->sendTemplate(clone $template);
		};
		$response = $this->runPresenter($other);

		self::assertInstanceOf(TextResponse::class, $response);
		self::assertNotSame($other->getTemplate(), $response->getSource());
	}

	// The trace takes `sendResponse(new TextResponse($template))` as the render of the template, and the response's
	// constructor as keeping nothing else of it.
	public function testATextResponseRendersTheTemplateItIsGivenWhenSent(): void
	{
		$file = sys_get_temp_dir() . '/' . uniqid('text-response-', true) . '.latte';
		file_put_contents($file, 'rendered {$name}');
		$template = new DefaultTemplate(new Engine());
		$template->setFile($file);
		$template->setParameters(['name' => 'once']);

		$response = new TextResponse($template);
		self::assertSame($template, $response->getSource());

		ob_start();
		try {
			$response->send(new Request(new UrlScript('http://localhost/')), new HttpResponse());
		} finally {
			$output = ob_get_clean();
			unlink($file);
		}

		self::assertSame('rendered once', $output);
	}

	public function testAnAbortStopsTheRunWhereverItIsRaised(): void
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['action'] = static function (): void {
			throw new AbortException();
		};
		$this->runPresenter($presenter);

		self::assertFalse(in_array('renderProbe', $presenter->log, true));
	}

	/**
	 * @param callable(LifecycleProbePresenter): void $hook
	 */
	private function sentTemplate(callable $hook): BridgeTemplate
	{
		$presenter = $this->createPresenter();
		$presenter->hooks['action'] = $hook;
		$response = $this->runPresenter($presenter);
		self::assertInstanceOf(TextResponse::class, $response);
		$template = $response->getSource();
		self::assertInstanceOf(BridgeTemplate::class, $template);

		return $template;
	}

	/**
	 * @return array{list<string>, list<string>}
	 */
	private static function described(BridgeTemplate $template): array
	{
		$parameters = [];
		foreach ($template->getParameters() as $name => $_) {
			$parameters[] = sprintf('%s', $name);
		}

		sort($parameters);
		$filters = [];
		foreach ($template->getLatte()->getFilters() as $name => $_) {
			$filters[] = sprintf('%s', $name);
		}

		sort($filters);

		return [$parameters, $filters];
	}

}
