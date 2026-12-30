<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Link\Parity;

use Nette\Application\IPresenter;
use Nette\Application\Routers\SimpleRouter;
use Nette\Bridges\ApplicationDI\PresenterFactoryCallback;
use Nette\Bridges\HttpDI\HttpExtension;
use Nette\DI\Compiler;
use Nette\DI\ContainerLoader;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\ChildPresenter;
use Tests\OriPhpstan\Nette\Integration\Link\Parity\Fixtures\ParentPresenter;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function count;
use function md5;
use function serialize;

/**
 * A link is checked against the class the presenter mapping names; the presenter that runs is the service
 * PresenterFactoryCallback creates for that class, which may be a subclass.
 */
final class PresenterServiceParityTest extends LinkParityTestCase
{

	public function testTheLinkReadsTheMappedClass(): void
	{
		self::assertSame(
			'ok: /?id=1&action=show&presenter=Parent',
			self::outcome(fn () => $this->source()->link('Parent:show', [1])),
		);
		$name = 'Parent';
		self::assertSame(ParentPresenter::class, $this->presenterFactory()->getPresenterClass($name));
	}

	public function testParentAndChildServices(): void
	{
		$callback = $this->presenterCallback(['parent' => ParentPresenter::class, 'child' => ChildPresenter::class]);
		self::assertSame('ok: ParentPresenter', $this->created($callback, ParentPresenter::class));
		self::assertSame('ok: ChildPresenter', $this->created($callback, ChildPresenter::class));
	}

	public function testAChildServiceAloneRunsForTheParent(): void
	{
		$callback = $this->presenterCallback(['child' => ChildPresenter::class]);
		self::assertSame('ok: ChildPresenter', $this->created($callback, ParentPresenter::class));
	}

	public function testAServiceOfTheParentTypeCreatingTheChild(): void
	{
		$callback = $this->presenterCallback(
			['parent' => ['type' => ParentPresenter::class, 'factory' => ChildPresenter::class]],
		);
		self::assertSame('ok: ChildPresenter', $this->created($callback, ParentPresenter::class));
	}

	public function testTwoChildServices(): void
	{
		$callback = $this->presenterCallback(['a' => ChildPresenter::class, 'b' => ChildPresenter::class]);
		$expected = 'Nette\Application\InvalidPresenterException: Multiple services of type ParentPresenter found: a, b.';
		if (InstalledVersionsGuard::satisfies('nette/application', '~3.2.0')) {
			$expected = 'ok: ParentPresenter';
		} elseif (InstalledVersionsGuard::satisfies('nette/application', '3.3.0')) {
			$expected = 'Nette\Application\InvalidPresenterException: No services of type ParentPresenter found.';
		}

		self::assertSame(
			$expected,
			$this->created($callback, ParentPresenter::class),
		);
	}

	public function testNoService(): void
	{
		$callback = $this->presenterCallback([]);
		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/application', '>=3.3')
				? 'Nette\Application\InvalidPresenterException: No services of type ParentPresenter found.'
				: 'ok: ParentPresenter',
			$this->created($callback, ParentPresenter::class),
		);
	}

	/**
	 * @param callable(class-string<IPresenter>): IPresenter $callback
	 * @param class-string<IPresenter> $class
	 */
	private function created(callable $callback, string $class): string
	{
		return self::withNotices(static fn () => (new ReflectionClass($callback($class)))->getShortName())[0];
	}

	/**
	 * @param array<string, mixed> $services
	 * @return callable(class-string<IPresenter>): IPresenter
	 */
	private function presenterCallback(array $services): callable
	{
		$loader = new ContainerLoader(TempDirectory::path('link-presenter-services'), true);
		$class = $loader->load(
			static function (Compiler $compiler) use ($services): void {
				$compiler->addExtension('http', new HttpExtension());
				$compiler->addConfig(['services' => $services + ['router' => SimpleRouter::class]]);
			},
			['link-presenter-services', md5(serialize($services)), VendorDirectory::name()],
		);
		$container = new $class();

		// The constructor takes the invalid link mode up to nette/application 3.2.
		$reflection = new ReflectionClass(
			PresenterFactoryCallback::class, // @phpstan-ignore classConstant.internalClass
		);
		$constructor = $reflection->getConstructor();
		self::assertNotNull($constructor);

		return $reflection->newInstanceArgs(
			count($constructor->getParameters()) === 3 ? [$container, 0, null] : [$container, null],
		);
	}

}
