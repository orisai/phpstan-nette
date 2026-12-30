<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use Latte\Engine;
use Nette\Application\BadRequestException;
use Nette\Application\Request;
use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationLatte\LatteFactory;
use Nette\Bridges\ApplicationLatte\TemplateFactory;
use Nette\Http;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\AttributedRuntimePresenter;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\RuntimePresenter;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\Latte3\UiLatteFactory;
use Tests\OriPhpstan\Nette\Toolkit\PresenterFactory;
use function implode;

/**
 * What the target of a link does with the request's parameters: both the action and the render method receive them,
 * checked again; a missing method needs a template; getParameter() reads them raw.
 */
final class RequestParameterParityTest extends LinkParityTestCase
{

	public function testActionAndRenderMethodsBothReceiveTheParameters(): void
	{
		self::assertSame(
			'ok / actionShow[5] ; renderShow["x"]',
			$this->request(['action' => 'show', 'id' => '5', 'slug' => 'x']),
		);
		// A link to Runtime:show needs only $id; the render method fails on the request it makes.
		self::assertSame(
			BadRequestException::class . ': Missing parameter $slug required by RuntimePresenter::renderShow() / actionShow[5]',
			$this->request(['action' => 'show', 'id' => '5']),
		);
		self::assertSame(
			BadRequestException::class . ': Argument $id passed to RuntimePresenter::renderClash() must be array, string given. / actionClash[5]',
			$this->request(['action' => 'clash', 'id' => '5']),
		);
		self::assertSame(
			BadRequestException::class . ': Argument $id passed to RuntimePresenter::actionShow() must be int, string given. / ',
			$this->request(['action' => 'show', 'id' => 'x', 'slug' => 'x']),
		);
		self::assertSame('ok / renderOnly[5]', $this->request(['action' => 'only', 'id' => '5']));
	}

	public function testAnActionWithoutAMethodNeedsATemplate(): void
	{
		$outcome = $this->request(['action' => 'nothing']);
		self::assertStringStartsWith(BadRequestException::class . ": Page not found. Missing template '", $outcome);
	}

	public function testActionNameGrammar(): void
	{
		self::assertSame(
			BadRequestException::class . ': Action name is not valid. / ',
			$this->request(['action' => 'foo-bar']),
		);
	}

	public function testGetParameterReadsTheRawRequest(): void
	{
		self::assertSame(
			'ok / getParameter(id)="5" ; getParameter(unknown)=null ; getParameters()={"action":"parameters","id":"5"}',
			$this->request(['action' => 'parameters', 'id' => '5', 'probe-page' => '2']),
		);
	}

	public function testGetParameterDefaultIsDeprecatedIn33(): void
	{
		$presenter = new RuntimePresenter();
		[$outcome, $notices] = self::withNotices(
			fn () => $this->runPresenter($presenter, ['action' => 'defaultArgument']),
		);

		self::assertSame('ok: ok / getParameter(unknown, fallback)="fallback"', $outcome);
		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/application', '>=3.3')
				? ['16384: Nette\Application\UI\Component::getParameter() parameter $default is deprecated, use operator ??']
				: [],
			$notices,
		);
	}

	/**
	 * @requires PHP >= 8.0
	 */
	public function testParameterAttributeIsCheckedWhenTheRequestStartsAndRequiredFrom331(): void
	{
		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/application', '>=3.3.1')
				? BadRequestException::class . ": Missing parameter 'required' required by presenter AttributedRuntime. / "
				: 'ok / required=uninitialized ; getParameter(required)=null',
			$this->runAttributed([]),
		);
		self::assertSame('ok / required=5 ; getParameter(required)=5', $this->runAttributed(['required' => '5']));
		self::assertSame(
			BadRequestException::class
				. ": Value passed to persistent parameter 'required' in presenter AttributedRuntime must be int, string given. / ",
			$this->runAttributed(['required' => 'x']),
		);
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function request(array $params): string
	{
		return $this->runPresenter(new RuntimePresenter(), $params);
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function runAttributed(array $params): string
	{
		$presenter = new AttributedRuntimePresenter();
		$outcome = self::outcome(
			fn () => $this->runOn($presenter, 'AttributedRuntime', $params + ['action' => 'default']),
		);

		return ($outcome === 'ok: ' ? 'ok' : $outcome) . ' / ' . implode(' ; ', $presenter->log);
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function runPresenter(RuntimePresenter $presenter, array $params): string
	{
		$outcome = self::outcome(fn () => $this->runOn($presenter, 'Runtime', $params));

		return ($outcome === 'ok: ' ? 'ok' : $outcome) . ' / ' . implode(' ; ', $presenter->log);
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function runOn(Presenter $presenter, string $name, array $params): string
	{
		$presenter->autoCanonicalize = false;
		PresenterFactory::inject(
			$presenter,
			new Http\Request(new Http\UrlScript('http://localhost/')),
			new TemplateFactory(self::latteFactory()),
			$this->presenterFactory(),
		);
		$presenter->run(new Request($name, 'GET', $params));

		return '';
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
