<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Tracing;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\AppendedHandlerPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\CompleteTemplatePresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\DetectedCsrfPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\EventfulWidget;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\FollowedGridControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\LifecycleEventsPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\MayRespondPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\OverriddenGetterControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\RequiresPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\Paths\StressPresenter;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\Outside\FollowedGridReplica;
use function array_map;
use function basename;
use function dirname;
use function getrusage;
use function realpath;
use function serialize;
use function sort;
use function sprintf;
use function str_replace;
use function strlen;
use function uniqid;

final class RenderContextTracerTest extends PHPStanTestCase
{

	use VersionGroupGate;

	public function testAVendorBodyTheTracedObjectRunsIsFollowed(): void
	{
		self::assertSame(
			[
				[
					'label' => FollowedGridReplica::class . '::render()',
					'file' => 'Outside/grid.latte',
					'filters' => ['cell' => true, 'vendorBuilt' => true],
				],
			],
			self::describe($this->walk()->factsFor(FollowedGridControl::class)),
		);
		self::assertSame(
			[],
			$this->walk()->factsFor(FollowedGridControl::class)->getRenderContexts()[0]->getOpenings(),
		);

		$replica = (new ReflectionClass(FollowedGridReplica::class))->getFileName();
		self::assertContains(
			$replica,
			$this->walk()->factsFor(FollowedGridControl::class)->getReadSet(),
			'a followed vendor body is an input of the facts',
		);
	}

	// Joins at every branch of a deep beforeRender() shared by forty actions keep each fact once: the facts stay
	// proportional to the names, and the walk does not grow with the branches.
	public function testRequiresActionsFailsEveryOtherAction(): void
	{
		$contexts = [];
		foreach ($this->walk()->factsFor(RequiresPresenter::class)->getRenderContexts() as $context) {
			$contexts[$context->getLabel()] = $context->getVariables()['shown'] ?? null;
		}

		$label = static fn (string $action): string => "action '$action' of " . RequiresPresenter::class;
		$context = static fn (string $action): array => ['always' => true, 'type' => "'$action'", 'reason' => null];
		self::assertSame(
			InstalledVersionsGuard::satisfies('nette/application', '>=3.2')
				? [$label('post') => $context('post'), $label('default') => $context('default')]
				: [
					$label('edit') => $context('edit'),
					$label('post') => $context('post'),
					$label('show') => $context('show'),
					$label('default') => $context('default'),
				],
			$contexts,
		);
	}

	// detectedCsrf() redirects (or fails without a link to make): the path calling it renders nothing.
	public function testDetectedCsrfEndsThePath(): void
	{
		$contexts = $this->walk()->factsFor(DetectedCsrfPresenter::class)->getRenderContexts();

		self::assertCount(1, $contexts);
		self::assertSame(
			['shown' => ['always' => true, 'type' => "'default'", 'reason' => null]],
			$contexts[0]->getVariables(),
		);
	}

	// nette/application 3.3: sendTemplate() runs completeTemplate() with the template it sends.
	public function testACompleteTemplateOverrideRunsWithTheSentTemplate(): void
	{
		$contexts = $this->walk()->factsFor(CompleteTemplatePresenter::class)->getRenderContexts();

		self::assertCount(1, $contexts);
		$expected = InstalledVersionsGuard::satisfies('nette/application', '^3.3')
			? ['completed' => ['always' => true, 'type' => '1', 'reason' => null]]
			: [];
		$expected['shown'] = ['always' => true, 'type' => "'default'", 'reason' => null];

		self::assertSame($expected, $contexts[0]->getVariables());
	}

	// canonicalize(), lastModified() and restoreRequest() may send a response or let the request run on: the paths that
	// render are the ones running past them, so what follows is still assigned on every path that renders.
	public function testCallsThatMayRespondLeaveBothOutcomes(): void
	{
		$contexts = [];
		foreach ($this->walk()->factsFor(MayRespondPresenter::class)->getRenderContexts() as $context) {
			$contexts[$context->getLabel()] = $context->getVariables();
		}

		$after = ['after' => ['always' => true, 'type' => '1', 'reason' => null]];
		$label = static fn (string $action): string => "action '$action' of " . MayRespondPresenter::class;
		self::assertSame(
			[$label('modified') => $after, $label('restored') => $after, $label('canonical') => $after],
			$contexts,
		);
	}

	// Presenter::run() fires onStartup, onRender and onShutdown; a handler the presenter appends runs there as an arm the
	// request may skip, its parameters bound to the fired arguments; the template renders after run() returns, so what an
	// onShutdown handler sets is rendered too.
	public function testPresenterEventHandlersRunAtTheirPoints(): void
	{
		$contexts = $this->walk()->factsFor(LifecycleEventsPresenter::class)->getRenderContexts();

		self::assertCount(1, $contexts);
		$reason = static fn (string $event): string => 'in a handler of ' . LifecycleEventsPresenter::class
			. '::' . $event . '(), which the event may not run';
		self::assertSame(
			[
				'bound' => ['always' => false, 'type' => '1', 'reason' => $reason('onRender')],
				'rendered' => ['always' => false, 'type' => "'yes'", 'reason' => $reason('onRender')],
				'started' => ['always' => false, 'type' => '1', 'reason' => $reason('onStartup')],
				'tooLate' => ['always' => false, 'type' => 'true', 'reason' => $reason('onShutdown')],
			],
			$contexts[0]->getVariables(),
		);
	}

	// A handler code the trace reads appends to an object runs where that object fires the event, bound to the fired
	// arguments; the handler appended to another object of the class does not run there.
	public function testAHandlerAppendedToAnObjectRunsWhereItFires(): void
	{
		$contexts = $this->walk()->factsFor(AppendedHandlerPresenter::class)->getRenderContexts();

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

	// A SmartObject magic property is read through its getter and written through its setter.
	public function testAMagicPropertyRunsItsGetterAndSetter(): void
	{
		$contexts = $this->walk()->factsFor(OverriddenGetterControl::class)->getRenderContexts();

		self::assertCount(1, $contexts);
		self::assertSame(
			['always' => true, 'type' => '1', 'reason' => null],
			$contexts[0]->getVariables()['fromGetter'] ?? null,
		);
	}

	public function testManyActionsAndSequentialBranchesStaySmall(): void
	{
		$start = self::cpuSeconds();
		$facts = $this->walk()->factsFor(StressPresenter::class);
		$elapsed = self::cpuSeconds() - $start;

		$contexts = $facts->getRenderContexts();
		self::assertCount(40, $contexts);
		self::assertLessThan(10.0, $elapsed, 'CPU seconds of the walk');
		self::assertLessThan(1_000_000, strlen(serialize($facts->toArray())));

		$beforeRender = 'conditionally in ' . StressPresenter::class . '::beforeRender()';
		foreach ($contexts as $index => $context) {
			$number = $index + 1;
			$variables = $context->getVariables();
			self::assertCount(28, $variables);
			self::assertSame(
				['always' => true, 'type' => (string) $number, 'reason' => null],
				$variables['action' . $number],
			);
			self::assertSame(
				[
					'always' => false,
					'type' => "'x'",
					'reason' => 'conditionally in ' . StressPresenter::class . '::action' . sprintf(
						'A%02d',
						$number,
					) . '()',
				],
				$variables['deep' . $number],
			);
			self::assertSame(
				['always' => false, 'type' => 'int<2, max>', 'reason' => $beforeRender],
				$variables['shared'],
			);
			self::assertSame(['always' => false, 'type' => '24', 'reason' => $beforeRender], $variables['shared24']);
			self::assertSame(['always' => true, 'type' => 'true', 'reason' => null], $variables['always']);
			self::assertCount(25, $context->getRegistrations('filter'));
			foreach ($context->getRegistrations('filter') as $registration) {
				self::assertCount(1, $registration['fact']->getSites());
			}
		}
	}

	// A pattern links the templates it matches, each a candidate of the render, up to a bound: beyond it the pattern
	// names nothing. The renderer and its templates are written under var/tmp, never under tests/: PHPStan 2.3.6
	// hashes the files of the Composer autoload paths in every analysis spawned meanwhile.
	public function testAPathPatternLinksTheTemplatesItMatchesUpToABound(): void
	{
		$id = str_replace('.', '', uniqid('', true));
		$scratch = dirname(__DIR__, 5) . '/var/tmp/pattern-renderer-' . $id;
		$className = 'PatternRenderer' . $id;
		$directory = $scratch . '/App/patterned';
		FileSystem::createDir($directory);
		try {
			FileSystem::write($scratch . '/App/' . $className . '.php', sprintf(<<<'PHP'
<?php declare(strict_types = 1);

final class %s
{

	public function render(string $name): string
	{
		return (new \Latte\Engine())->renderToString(__DIR__ . '/patterned/page-' . $name . '.latte', ['title' => 'x']);
	}

}

PHP, $className));
			require_once $scratch . '/App/' . $className . '.php';

			foreach (['page-a', 'page-b', 'other'] as $name) {
				FileSystem::write($directory . '/' . $name . '.latte', '');
			}

			self::assertSame(['page-a.latte', 'page-b.latte'], $this->linked($className, $scratch . '/App'));

			for ($i = 0; $i < RenderFactsAssembler::MAX_PATTERN_FILES; $i++) {
				FileSystem::write($directory . '/page-' . $i . '.latte', '');
			}

			self::assertSame([], $this->linked($className, $scratch . '/App'));
		} finally {
			FileSystem::delete($scratch);
		}
	}

	/**
	 * @return list<string>
	 */
	private function linked(string $className, string $appRoot): array
	{
		$discovery = $this->walk($appRoot)->factsFor($className)->getDiscovery();
		self::assertNotNull($discovery);
		$linked = [];
		foreach ($discovery->getViewCandidates() as $candidates) {
			foreach ($candidates as $candidate) {
				$linked[] = basename($candidate->getPath());
			}
		}

		sort($linked);

		return $linked;
	}

	/**
	 * @return list<array{label: string, file: string|null, filters: array<string, bool>}>
	 */
	private static function describe(PhpRenderFacts $facts): array
	{
		return array_map(
			static fn ($context): array => [
				'label' => $context->getLabel(),
				'file' => $context->getFile(),
				'filters' => array_map(
					static fn (array $registration): bool => $registration['always'],
					$context->getRegistrations('filter'),
				),
			],
			$facts->getRenderContexts(),
		);
	}

	private function walk(?string $appRoot = null): RenderFactsAssembler
	{
		$appRoot = realpath($appRoot ?? __DIR__ . '/../Fixtures/App');
		self::assertNotFalse($appRoot);

		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		return new RenderFactsAssembler(
			self::createReflectionProvider(),
			new MethodSummaries($parser),
			[$appRoot],
			new TemplateFactoryDefaultResolver(null),
			new DiscoveryResolver(null, [], dirname($appRoot)),
			ScopeValueTypers::create(self::getContainer()),
		);
	}

	// CPU time of this process, user and system: a loaded machine stretches the wall clock, not this.
	private static function cpuSeconds(): float
	{
		$usage = getrusage();
		self::assertIsArray($usage);

		return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1e6
			+ $usage['ru_stime.tv_sec'] + $usage['ru_stime.tv_usec'] / 1e6;
	}

}
