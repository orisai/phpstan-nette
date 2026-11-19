<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle;

use Nette\Application\BadRequestException;
use Nette\Application\Request;
use Nette\Application\Responses\TextResponse;
use Nette\Http;
use Tests\OriPhpstan\Nette\Integration\Latte\Parity\Lifecycle\Fixtures\RequiresProbePresenter;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\PresenterFactory;

// #[Requires] as the installed nette/application enforces it: `actions` fails every other action, of the class
// before startup and of a method before it runs; `methods` depends on the request. nette/application 3.1 has no
// AccessPolicy and ignores the attribute.
final class RequiresParityTest extends BaseTestCase
{

	/**
	 * @requires PHP >= 8.0
	 */
	public function testRequiresActions(): void
	{
		$enforced = InstalledVersionsGuard::satisfies('nette/application', '>=3.2');

		self::assertSame('default', $this->request('default'));
		self::assertSame($enforced ? 'error' : 'edit', $this->request('edit'));
		self::assertSame($enforced ? 'error' : 'show', $this->request('show'));
		self::assertSame($enforced ? 'error' : 'post', $this->request('post'));
		self::assertSame('post', $this->request('post', 'POST'));
	}

	private function request(string $action, string $method = 'GET'): string
	{
		$presenter = new RequiresProbePresenter();
		$presenter->autoCanonicalize = false;
		PresenterFactory::inject(
			$presenter,
			new Http\Request(new Http\UrlScript('http://localhost/'), [], [], [], [], $method),
		);
		try {
			$response = $presenter->run(new Request('Requires', $method, ['action' => $action]));
		} catch (BadRequestException $e) {
			return 'error';
		}

		self::assertInstanceOf(TextResponse::class, $response);

		return (string) $response->getSource();
	}

}
