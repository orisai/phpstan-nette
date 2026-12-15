<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\DicTracing;

use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Dic\Metadata\MultiContainerRegistry;
use OriPhpstan\Nette\DicTracing\ContainerEventHandlers;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\New_;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\DicTracing\Fixtures\FactoryEventsPresenter;
use Tests\OriPhpstan\Nette\Unit\DicTracing\Fixtures\WiredEventsHandler;
use Tests\OriPhpstan\Nette\Unit\DicTracing\Fixtures\WiredEventsPresenter;
use Tests\OriPhpstan\Nette\Unit\DicTracing\Fixtures\WiredEventsWidget;
use Tests\OriPhpstan\Nette\Unit\DicTracing\Fixtures\WiredEventsWidgetFactory;
use function array_map;
use function assert;
use function count;
use function dirname;
use function realpath;

final class ContainerEventHandlersTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const LOADER = __DIR__ . '/Fixtures/wired-events-container-loader.php';

	private const FACTORY_LOADER = __DIR__ . '/Fixtures/factory-events-container-loader.php';

	public function testTheCompiledSetupAppendsTheHandlers(): void
	{
		$container = (require self::LOADER)['default'];
		$presenter = $container->getService('presenter');
		assert($presenter instanceof WiredEventsPresenter);

		self::assertCount(1, $presenter->onStartup);
		self::assertSame([$container->getService('handler'), 'started'], $presenter->onStartup[0]);
		self::assertSame([WiredEventsHandler::class, 'rendered'], $presenter->onRender[0]);
		self::assertSame([], $presenter->onShutdown);
		$factory = $container->getService('widgetFactory');
		assert($factory instanceof WiredEventsWidgetFactory);
		self::assertSame([$container->getService('handler'), 'started'], $factory->create()->onLoad[0]);
	}

	public function testTheHandlersAreReadAsMethodsOfTheirClass(): void
	{
		$source = new ContainerEventHandlers(
			new MultiContainerRegistry(self::LOADER),
			self::createReflectionProvider(),
		);
		$class = self::createReflectionProvider()->getClass(WiredEventsPresenter::class);

		$startup = $source->appendedHandlers($class, 'onStartup');
		self::assertSame(
			['[new \\' . WiredEventsHandler::class . '(), \'started\']'],
			self::printed($startup->getHandlers()),
		);
		self::assertCount(1, $startup->getFiles());
		self::assertSame(
			['[\\' . WiredEventsHandler::class . '::class, \'rendered\']'],
			self::printed($source->appendedHandlers($class, 'onRender')->getHandlers()),
		);
		self::assertSame([], $source->appendedHandlers($class, 'onShutdown')->getHandlers());
		self::assertSame(
			[],
			$source->appendedHandlers(
				self::createReflectionProvider()->getClass(WiredEventsHandler::class),
				'onStartup',
			)->getHandlers(),
		);
	}

	/**
	 * The handlers the container appends run where the presenter fires the event, bound to the fired arguments; the
	 * compiled container joins the files the facts depend on.
	 */
	public function testTheValueOfTheHandlersNamesWhatTheContainerAppends(): void
	{
		$source = new ContainerEventHandlers(
			new MultiContainerRegistry(self::LOADER),
			self::createReflectionProvider(),
		);
		$presenter = WiredEventsPresenter::class;
		$value = $source->handlersValue($presenter, 'onStartup');

		self::assertNotSame($value, $source->handlersValue($presenter, 'onRender'));
		self::assertNotSame($value, $source->handlersValue($presenter, 'onShutdown'));
		self::assertNotSame(
			$source->handlersValue($presenter, 'onShutdown'),
			$source->handlersValue(WiredEventsHandler::class, 'onShutdown'),
		);
		self::assertSame(
			'',
			(new ContainerEventHandlers(new MultiContainerRegistry(null), self::createReflectionProvider()))
				->handlersValue($presenter, 'onStartup'),
		);
	}

	public function testTheHandlersTheContainerAppendsRunWhereThePresenterFiresTheEvent(): void
	{
		$root = realpath(__DIR__ . '/Fixtures');
		self::assertNotFalse($root);

		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$facts = (new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$root],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($root)),
			ScopeValueTypers::create(self::getContainer()),
			null,
			[],
			[],
			null,
			[new ContainerEventHandlers(new MultiContainerRegistry(self::LOADER), self::createReflectionProvider())],
		))->factsFor(WiredEventsPresenter::class);

		$contexts = $facts->getRenderContexts();
		self::assertCount(1, $contexts);
		$reason = static fn (string $event): string => 'in a handler of ' . WiredEventsPresenter::class . '::' . $event
			. '(), which the event may not run';
		self::assertSame(
			[
				'rendered' => ['always' => false, 'type' => '1', 'reason' => $reason('onRender')],
				'started' => ['always' => false, 'type' => 'true', 'reason' => $reason('onStartup')],
				'title' => ['always' => true, 'type' => "'Wired'", 'reason' => null],
			],
			$contexts[0]->getVariables(),
		);

		$containerFile = (new MultiContainerRegistry(self::LOADER))->getContainerFilePaths()[0];
		self::assertContains($containerFile, $facts->toArray()['readSet']);
	}

	public function testAGeneratedFactoryAndASubclassServiceAppendTheHandlersOfWhatTheyCreate(): void
	{
		$source = new ContainerEventHandlers(
			new MultiContainerRegistry(self::LOADER),
			self::createReflectionProvider(),
		);
		$provider = self::createReflectionProvider();

		self::assertSame(
			['[new \\' . WiredEventsHandler::class . '(), \'started\']'],
			self::printed(
				$source->appendedHandlers($provider->getClass(WiredEventsWidget::class), 'onLoad')->getHandlers(),
			),
		);
		self::assertSame(
			['[new \\' . WiredEventsHandler::class . '(), \'started\']'],
			self::printed($source->appendedHandlers($provider->getClass(Presenter::class), 'onStartup')->getHandlers()),
		);
	}

	/**
	 * A service a factory method creates, or a lazy ghost, appends to what it creates, not to the service created by
	 * `new` before it; a handler spanning lines is read whole, one declaring a named function inside is not read.
	 */
	public function testAppendsBelongToTheServiceTheirMethodCreates(): void
	{
		$container = (require self::FACTORY_LOADER)['default'];
		$made = $container->getService('presenterMade');
		assert($made instanceof FactoryEventsPresenter);
		self::assertSame([$container->getService('handler'), 'started'], $made->onStartup[0]);

		$source = new ContainerEventHandlers(
			new MultiContainerRegistry(self::FACTORY_LOADER),
			self::createReflectionProvider(),
		);
		$provider = self::createReflectionProvider();
		$handled = static fn (string $class, string $event): array => self::printed(
			$source->appendedHandlers($provider->getClass($class), $event)->getHandlers(),
		);

		self::assertSame(
			[
				'[\\' . WiredEventsHandler::class . '::class, \'rendered\']',
				'[new \\' . WiredEventsHandler::class . '(), \'started\']',
			],
			$handled(FactoryEventsPresenter::class, 'onStartup'),
		);
		self::assertSame(
			['[new \\' . WiredEventsHandler::class . '(), \'started\']'],
			$handled(WiredEventsPresenter::class, 'onStartup'),
		);
		self::assertSame([], $handled(WiredEventsPresenter::class, 'onLoad'));
		self::assertSame(
			[
				'[new \\' . WiredEventsHandler::class . '(), \'started\']',
				'[\\' . WiredEventsHandler::class . '::class, \'rendered\']',
			],
			$handled(WiredEventsWidget::class, 'onLoad'),
		);
		self::assertSame([], $handled(WiredEventsPresenter::class, 'onRender'));
	}

	/**
	 * @param list<array{0: Expr, 1: mixed, 2?: mixed}> $handlers
	 * @return list<string>
	 */
	private static function printed(array $handlers): array
	{
		return array_map(static function (array $handler): string {
			assert($handler[0] instanceof Array_ && count($handler[0]->items) === 2);
			assert(
				$handler[0]->items[0]->value instanceof New_ || $handler[0]->items[0]->value instanceof ClassConstFetch,
			);

			return (new Standard())->prettyPrintExpr($handler[0]);
		}, $handlers);
	}

}
