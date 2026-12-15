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
use function var_export;

/**
 * The invalidLinkMode ApplicationExtension gives every presenter service: a warning in production, the error printed
 * into the link in debug mode, with the warning unless `silentLinks`.
 */
final class InvalidLinkModeConfigurationParityTest extends LinkParityTestCase
{

	public function testModeByDebugModeAndSilentLinks(): void
	{
		self::assertSame(Presenter::InvalidLinkWarning, $this->mode(false, false));
		self::assertSame(Presenter::InvalidLinkWarning, $this->mode(false, true));
		self::assertSame(Presenter::InvalidLinkTextual | Presenter::InvalidLinkWarning, $this->mode(true, false));
		self::assertSame(Presenter::InvalidLinkTextual, $this->mode(true, true));
	}

	private function mode(bool $debugMode, bool $silentLinks): ?int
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
		$container = new $class();
		self::assertInstanceOf(Container::class, $container);
		$presenter = $container->createService('presenter');
		self::assertInstanceOf(SourcePresenter::class, $presenter);

		return $presenter->invalidLinkMode;
	}

}
