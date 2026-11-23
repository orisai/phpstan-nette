<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Component\Events;

use OriPhpstan\Nette\Component\Tracing\Events\CrossClassEventHandlers;
use OriPhpstan\Nette\Component\Tracing\Events\EventAppendIndex;
use OriPhpstan\Nette\Component\Tracing\TracedComponentChildren;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Cache\Cache;
use PHPStan\File\FileFinder;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Component\Events\Fixtures\AppendsGrid;
use function assert;
use function dirname;
use function realpath;

// Handlers another class appends to an event of the traced class run where it fires the event, each as an arm the
// event may skip, in the frame of the appending method: the object appended to is the firing object, the appending
// class's own `$this` is not.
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

	private static function index(): EventAppendIndex
	{
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$fileFinder = self::getContainer()->getService('fileFinderAnalyse');
		assert($fileFinder instanceof FileFinder);

		return new EventAppendIndex(
			[__DIR__ . '/Fixtures'],
			$fileFinder,
			$parser,
			self::getContainer()->getByType(Cache::class),
		);
	}

	private static function assembler(): RenderFactsAssembler
	{
		$root = realpath(__DIR__ . '/Fixtures');
		self::assertNotFalse($root);
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');
		assert($parser instanceof Parser);
		$summaries = new MethodSummaries($parser);
		$provider = self::createReflectionProvider();
		$index = self::index();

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
			[new CrossClassEventHandlers(
				$index,
				new TracedComponentChildren($provider, $summaries, [$root]),
				$summaries,
				$provider,
			)],
		);
	}

}
