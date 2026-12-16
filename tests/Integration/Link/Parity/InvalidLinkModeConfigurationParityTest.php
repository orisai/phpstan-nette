<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use Nette\Application\UI\Presenter;
use Nette\Bridges\ApplicationDI\ApplicationExtension;
use Nette\Bridges\ApplicationDI\RoutingExtension;
use Nette\Bridges\HttpDI\HttpExtension;
use Nette\DI\Compiler;
use Nette\DI\Container;
use Nette\DI\ContainerLoader;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\SourcePresenter;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function assert;
use function var_export;

/**
 * The invalidLinkMode ApplicationExtension gives every presenter service: a warning in production, the error printed
 * into the link in debug mode, with the warning unless `silentLinks`.
 */
final class InvalidLinkModeConfigurationParityTest extends LinkParityTestCase
{

	public function testModeByDebugModeAndSilentLinks(): void
	{
		$this->assertMode(Presenter::InvalidLinkWarning, false, false);
		$this->assertMode(Presenter::InvalidLinkWarning, false, true);
		$this->assertMode(Presenter::InvalidLinkTextual | Presenter::InvalidLinkWarning, true, false);
		$this->assertMode(Presenter::InvalidLinkTextual, true, true);
	}

	private function assertMode(int $expected, bool $debugMode, bool $silentLinks): void
	{
		$loader = new ContainerLoader(TempDirectory::path('link-invalid-mode'), true);
		$class = $loader->load(
			static function (Compiler $compiler) use ($debugMode, $silentLinks): void {
				$compiler->addExtension('http', new HttpExtension());
				$compiler->addExtension('routing', new RoutingExtension());
				$compiler->addExtension('application', new ApplicationExtension($debugMode));
				$compiler->addConfig([
					'application' => ['silentLinks' => $silentLinks, 'scanDirs' => false, 'scanComposer' => false],
					'services' => ['presenter' => SourcePresenter::class],
				]);
			},
			['link-invalid-mode', var_export([$debugMode, $silentLinks], true), VendorDirectory::name()],
		);
		$presenter = self::container(new $class())->createService('presenter');
		self::assertInstanceOf(SourcePresenter::class, $presenter);

		self::assertSame($expected, $presenter->invalidLinkMode);
	}

	private static function container(object $container): Container
	{
		assert($container instanceof Container);

		return $container;
	}

}
