<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use Nette\Application\LinkGenerator;
use Nette\Application\PresenterFactory as NettePresenterFactory;
use Nette\Application\Request;
use Nette\Application\Routers\SimpleRouter;
use Nette\Application\UI\Presenter;
use Nette\Http;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\SourcePresenter;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\PresenterFactory;
use Throwable;
use function get_class;
use function parse_str;
use function parse_url;
use function restore_error_handler;
use function set_error_handler;
use function str_replace;
use const PHP_URL_QUERY;

abstract class LinkParityTestCase extends BaseTestCase
{

	protected const FIXTURES = 'Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures';

	protected function presenterFactory(): NettePresenterFactory
	{
		$factory = new NettePresenterFactory();
		$factory->setMapping(['*' => self::FIXTURES . '\*Module\*Presenter']);

		return $factory;
	}

	protected function linkGenerator(?NettePresenterFactory $factory = null): LinkGenerator
	{
		return new LinkGenerator(
			new SimpleRouter(),
			new Http\UrlScript('http://localhost/'),
			$factory ?? $this->presenterFactory(),
		);
	}

	/**
	 * Runs the presenter on a request ending in its action, so it is the current presenter of the links made after.
	 *
	 * @template T of Presenter
	 * @param T $presenter
	 * @param array<string, mixed> $params
	 * @return T
	 */
	protected function current(
		Presenter $presenter,
		string $name,
		array $params = [],
		?NettePresenterFactory $factory = null,
		int $invalidLinkMode = Presenter::InvalidLinkException
	): Presenter
	{
		$presenter->autoCanonicalize = false;
		PresenterFactory::inject(
			$presenter,
			new Http\Request(new Http\UrlScript('http://localhost/')),
			null,
			$factory ?? $this->presenterFactory(),
			new SimpleRouter(),
		);
		$presenter->invalidLinkMode = $invalidLinkMode;
		$params['action'] ??= 'default';
		$presenter->run(new Request($name, 'GET', $params));

		return $presenter;
	}

	/**
	 * @param array<string, mixed> $params
	 */
	protected function source(array $params = [], int $invalidLinkMode = Presenter::InvalidLinkException): SourcePresenter
	{
		return $this->current(new SourcePresenter(), 'Source', $params, null, $invalidLinkMode);
	}

	protected static function requireApplication(string $constraint): void
	{
		$reason = InstalledVersionsGuard::unmetReason('nette/application', $constraint);
		if ($reason !== null) {
			self::markTestSkipped($reason);
		}
	}

	/**
	 * @return array<mixed>
	 */
	protected static function query(string $url): array
	{
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

		return $query;
	}

	/**
	 * The class and message of what the callback throws, or the string it returns; fixture classes are named without
	 * their namespace.
	 *
	 * @param callable(): mixed $callback
	 */
	protected static function outcome(callable $callback): string
	{
		try {
			$result = 'ok: ' . (string) $callback();
		} catch (Throwable $e) {
			$result = get_class($e) . ': ' . $e->getMessage();
		}

		return str_replace(self::FIXTURES . '\\', '', $result);
	}

	/**
	 * Runs the callback with every PHP notice, warning and deprecation collected instead of reported.
	 *
	 * @param callable(): mixed $callback
	 * @return array{string, list<string>}
	 */
	protected static function withNotices(callable $callback): array
	{
		$notices = [];
		set_error_handler(static function (int $level, string $message) use (&$notices): bool {
			$notices[] = $level . ': ' . str_replace(self::FIXTURES . '\\', '', $message);

			return true;
		});
		try {
			$outcome = self::outcome($callback);
		} finally {
			restore_error_handler();
		}

		return [$outcome, $notices];
	}

}
