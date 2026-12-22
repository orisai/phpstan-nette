<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events;

use OriPhpstan\Nette\Component\Tracing\Events\CrossClassEventHandlers;
use OriPhpstan\Nette\Component\Tracing\Events\EventAppendIndex;
use OriPhpstan\Nette\Component\Tracing\Events\ResolvedAppendStore;
use OriPhpstan\Nette\Component\Tracing\TracedComponentChildren;
use OriPhpstan\Nette\Component\Tree\ComponentChildren;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Cache\Cache;
use PHPStan\Cache\MemoryCacheStorage;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures\AppendsGrid;
use Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures\AppendsPresenter;
use Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures\QuietGrid;
use Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures\SharingGrid;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLine\OneLineGrid;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\AppendedHandlerPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\EventfulWidget;
use function assert;
use function dirname;
use function realpath;

/**
 * Handlers another class appends to an event of the traced class run where it fires the event, as arms the event may
 * skip, in the frame of the appending method.
 */
final class CrossClassEventHandlersTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testTheHandlersOtherClassesAppendRunWhereTheGridFires(): void
	{
		$facts = self::assembler()->factsFor(AppendsGrid::class);
		$contexts = $facts->getRenderContexts();
		self::assertCount(1, $contexts);
		$reason = 'in a handler of ' . AppendsGrid::class . '::handleReload(), which the event may not run';
		self::assertSame(
			[
				'captured' => ['always' => false, 'type' => '1', 'reason' => $reason],
				'logged' => ['always' => false, 'type' => '1', 'reason' => $reason],
				'refreshed' => ['always' => false, 'type' => "'yes'", 'reason' => $reason],
				'reloaded' => ['always' => false, 'type' => 'true', 'reason' => $reason],
				'title' => ['always' => true, 'type' => "'Grid'", 'reason' => null],
			],
			$contexts[0]->getVariables(),
		);
		self::assertContains(__DIR__ . '/Fixtures/AppendsPresenter.php', $facts->toArray()['readSet']);
		self::assertNotContains(__DIR__ . '/Fixtures/AppendsOther.php', $facts->toArray()['readSet']);
	}

	public function testAHandlerFillsTheTemplateOfTheGridAnyOfItsVariablesHolds(): void
	{
		$contexts = self::assembler()->factsFor(SharingGrid::class)->getRenderContexts();
		$variable = [
			'always' => false,
			'type' => '1',
			'reason' => 'in a handler of ' . SharingGrid::class . '::render(), which the event may not run',
		];

		self::assertCount(1, $contexts);
		self::assertSame(
			['assigned' => $variable, 'bound' => $variable, 'iterated' => $variable],
			$contexts[0]->getVariables(),
		);
	}

	public function testAHandlerTheTraceSawAppendedKeepsItsCaptures(): void
	{
		$root = dirname(__DIR__, 2) . '/Latte/Bridge/Fixtures/App/Paths';
		$contexts = self::assembler($root)->factsFor(AppendedHandlerPresenter::class)->getRenderContexts();

		self::assertCount(1, $contexts);
		self::assertSame(
			[
				'label' => [
					'always' => false,
					'type' => 'string',
					'reason' => 'in a handler of ' . EventfulWidget::class . '::load(), which the event may not run',
				],
			],
			$contexts[0]->getVariables(),
		);
	}

	public function testAHandlerAppendedInTheSecondClassOfALineRuns(): void
	{
		$root = dirname(__DIR__, 2) . '/Latte/Bridge/Fixtures/App/OneLine';
		$contexts = self::assembler($root)->factsFor(OneLineGrid::class)->getRenderContexts();

		self::assertCount(1, $contexts);
		self::assertSame(
			[
				'title' => ['always' => true, 'type' => "'Grid'", 'reason' => null],
				'wired' => [
					'always' => false,
					'type' => 'true',
					'reason' => 'in a handler of ' . OneLineGrid::class . '::handleReload(), which the event may not run',
				],
			],
			$contexts[0]->getVariables(),
		);
	}

	public function testAHandlerTheSourceCannotReadOpensWhatTheEventMayDo(): void
	{
		$cache = new Cache(new MovedHandlersCacheStorage());
		self::index(null, $cache)->appendsOf('onQuiet');
		$context = self::assembler(null, self::index(null, $cache))->factsFor(
			QuietGrid::class,
		)->toArray()['renderContexts'][0];

		$method = QuietGrid::class . '::handleQuiet()';
		self::assertSame(['title' => ['always' => true, 'type' => "'Quiet'", 'reason' => null]], $context['variables']);
		self::assertSame(
			[
				['type' => 'filter', 'reason' => 'renderer in unread call', 'method' => $method],
				['type' => 'function', 'reason' => 'renderer in unread call', 'method' => $method],
				['type' => 'tag', 'reason' => 'renderer in unread call', 'method' => $method],
				['type' => 'variable', 'reason' => 'renderer in unread call', 'method' => $method],
			],
			$context['openings'],
		);
	}

	public function testTheAppendsAreKeptAsPlainFactsPerFile(): void
	{
		$facts = [];
		foreach (self::index()->factsOf(__DIR__ . '/Fixtures/AppendsPresenter.php') as $append) {
			$facts[] = [
				$append->getMethod(),
				$append->getEvent(),
				$append->getOrigins(),
				$append->getVariable(),
			];
		}

		self::assertSame(
			[
				['actionDefault', 'onReload', [['child', 'grid']], null],
				['wireMore', 'onReload', [['child', 'grid']], null],
				['createComponentGrid', 'onReload', [['call', 'create', 'property', 'gridFactory'], ['child', 'grid']], 'grid'],
				['createComponentGrid', 'onReload', [['call', 'create', 'property', 'gridFactory'], ['child', 'grid']], 'grid'],
			],
			$facts,
		);
		self::assertSame([], self::index()->factsOf(__DIR__ . '/Fixtures/AppendsGridFactory.php'));
	}

	public function testTheValueOfTheHandlersNamesTheAppendsReachingTheClass(): void
	{
		$grid = AppendsGrid::class;
		$value = self::source()->handlersValue($grid, 'onReload');

		self::assertSame($value, self::source()->handlersValue($grid, 'onReload'));
		self::assertNotSame($value, self::source()->handlersValue($grid, 'onMissing'));
		self::assertSame(
			self::source()->handlersValue($grid, 'onMissing'),
			self::source()->handlersValue(AppendsPresenter::class, 'onReload'),
		);
	}

	/** A run after the one resolving the appends serves the kept classes: the same value, no tree traced. */
	public function testAKeptResolutionTracesNoTree(): void
	{
		$cache = new Cache(new MemoryCacheStorage());
		$grid = AppendsGrid::class;
		$cold = self::countingChildren();
		$value = self::source(null, null, $cold, $cache)->handlersValue($grid, 'onReload');
		$warm = self::countingChildren();

		self::assertGreaterThan(0, $cold->count);
		self::assertSame($value, self::source(null, null, $warm, $cache)->handlersValue($grid, 'onReload'));
		self::assertSame(0, $warm->count);
	}

	private static function countingChildren(): CountingComponentChildren
	{
		$root = realpath(__DIR__ . '/Fixtures');
		self::assertNotFalse($root);
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);

		return new CountingComponentChildren(
			new TracedComponentChildren(self::createReflectionProvider(), new MethodSummaries($parser), [$root]),
		);
	}

	private static function index(?string $root = null, ?Cache $cache = null): EventAppendIndex
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$fileFinder = self::getContainer()->getService('fileFinderAnalyse');
		assert($fileFinder instanceof FileFinder);

		return new EventAppendIndex(
			[$root ?? __DIR__ . '/Fixtures'],
			$fileFinder,
			$parser,
			$cache ?? self::getContainer()->getByType(Cache::class),
		);
	}

	private static function assembler(?string $root = null, ?EventAppendIndex $index = null): RenderFactsAssembler
	{
		$root = realpath($root ?? __DIR__ . '/Fixtures');
		self::assertNotFalse($root);
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$summaries = new MethodSummaries($parser);
		$provider = self::createReflectionProvider();

		return new RenderFactsAssembler(
			$provider,
			$summaries,
			[$root],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($root)),
			ScopeValueTypers::create(self::getContainer()),
			null,
			[],
			[],
			null,
			[self::source($root, $summaries, null, null, $index)],
		);
	}

	private static function source(
		?string $root = null,
		?MethodSummaries $summaries = null,
		?ComponentChildren $children = null,
		?Cache $cache = null,
		?EventAppendIndex $index = null
	): CrossClassEventHandlers
	{
		$root = realpath($root ?? __DIR__ . '/Fixtures');
		self::assertNotFalse($root);
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$summaries ??= new MethodSummaries($parser);
		$provider = self::createReflectionProvider();

		return new CrossClassEventHandlers(
			$index ?? self::index($root),
			$children ?? new TracedComponentChildren($provider, $summaries, [$root]),
			$summaries,
			$provider,
			new ResolvedAppendStore($cache ?? new Cache(new MemoryCacheStorage()), $provider),
		);
	}

}
