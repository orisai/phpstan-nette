<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryRecordSource;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryResolver;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Bridge\PhpFactsCache;
use OriPhpstan\Nette\Latte\Bridge\RenderFactsAssembler;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Bridge\TemplateProperties\OutsideTemplateWrites;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Cache\TemplateNeighbourhood;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\ProviderAvailabilityChecker;
use OriPhpstan\Nette\Latte\Includes\RenderTimeCustoms;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Postprocess\ProviderMacroScanner;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PHPStan\Parser\Parser;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScopeValueTypers;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Discovery\Fixtures\FixtureRecordSourceContainer;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsControlRenderer;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsDisagreeingControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsStandaloneControl;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsUserService;
use Tests\OriPhpstan\Nette\Unit\Latte\Includes\Fixtures\App\FactoryVarsVendorDefaultPresenter;
use function array_map;
use function realpath;

/** The all-renderers guard over PhpRenderFacts::getCreateTemplateControl(), on the FactoryVars renderer fixtures. */
final class ProviderAvailabilityCheckerTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const AppFixtureDir = __DIR__ . '/Fixtures/App';

	private const TemplateRel = 'page.latte';

	private const CONTROL_SITE = ['macro' => ProviderMacroScanner::MACRO_CONTROL, 'provider' => ProviderMacroScanner::PROVIDER_UI_CONTROL, 'line' => 3];

	public function testReportsWhenTheOnlyLinkedRendererProvesControlNone(): void
	{
		$diagnostics = $this->check([FactoryVarsStandaloneControl::class], [self::CONTROL_SITE]);

		self::assertCount(1, $diagnostics);
		self::assertSame(ProviderAvailabilityChecker::IDENTIFIER, $diagnostics[0]->getIdentifier());
		self::assertSame(3, $diagnostics[0]->getLatteLine());
		self::assertStringContainsString(
			'{control}',
			$diagnostics[0]->getMessage() . ' | ' . $diagnostics[0]->getTip(),
		);
		self::assertStringContainsString(
			'uiControl',
			$diagnostics[0]->getMessage() . ' | ' . $diagnostics[0]->getTip(),
		);
		self::assertStringContainsString(
			'standalone',
			$diagnostics[0]->getMessage() . ' | ' . $diagnostics[0]->getTip(),
		);
	}

	public function testTheRenderersOfAnIncluderDecideToo(): void
	{
		$including = ['partial.latte' => 'text', self::TemplateRel => "{include 'partial.latte'}\n"];

		$diagnostics = $this->check(
			[FactoryVarsStandaloneControl::class],
			[self::CONTROL_SITE],
			true,
			$including,
			'partial.latte',
		);
		self::assertCount(1, $diagnostics);
		self::assertSame(ProviderAvailabilityChecker::IDENTIFIER, $diagnostics[0]->getIdentifier());

		self::assertSame(
			[],
			$this->check([FactoryVarsControlRenderer::class], [self::CONTROL_SITE], true, $including, 'partial.latte'),
		);
	}

	public function testPossiblyUnavailableWhenNoIncludeLayoutOrRendererReachesTheTemplate(): void
	{
		$diagnostics = $this->check([], [self::CONTROL_SITE]);

		self::assertCount(1, $diagnostics);
		self::assertSame(ProviderAvailabilityChecker::POSSIBLY_IDENTIFIER, $diagnostics[0]->getIdentifier());
		self::assertSame(3, $diagnostics[0]->getLatteLine());
		self::assertSame(
			'{control} needs the uiControl provider, which might be undefined here. | It is only available when createTemplate() receives a control, but no renderer of this template is known (no include, layout or renderer reaches the template), so this macro may fatal at runtime.',
			$diagnostics[0]->getMessage() . ' | ' . $diagnostics[0]->getTip(),
		);
	}

	public function testSilentWhenOnlyAnIncludeReachesTheTemplate(): void
	{
		self::assertSame(
			[],
			$this->check([], [self::CONTROL_SITE], true, ['includer.latte' => "{include 'page.latte'}\n"]),
		);
	}

	public function testPossiblyUnavailableWhenNoLinkedRendererQualifies(): void
	{
		$diagnostics = $this->check([FactoryVarsUserService::class], [self::CONTROL_SITE]);

		self::assertCount(1, $diagnostics);
		self::assertSame(ProviderAvailabilityChecker::POSSIBLY_IDENTIFIER, $diagnostics[0]->getIdentifier());
		self::assertStringContainsString(
			'no renderer of this template is known (none of its renderers (' . FactoryVarsUserService::class
			. ') could be analysed)',
			$diagnostics[0]->getMessage() . ' | ' . $diagnostics[0]->getTip(),
		);
	}

	public function testSilentWithoutProviderMacroSitesWhenNoRendererIsKnown(): void
	{
		self::assertSame([], $this->check([], []));
	}

	public function testSilentWhenTheOnlyLinkedRendererProvesControlSelf(): void
	{
		self::assertSame([], $this->check([FactoryVarsControlRenderer::class], [self::CONTROL_SITE]));
	}

	/** A provider macro such as {plink} is silenced by CONTROL_SELF the same way as {control}. */
	public function testSilentForAPresenterMacroWhenTheOnlyLinkedRendererProvesControlSelf(): void
	{
		$plinkSite = ['macro' => ProviderMacroScanner::MACRO_PLINK, 'provider' => ProviderMacroScanner::PROVIDER_UI_PRESENTER, 'line' => 3];

		self::assertSame([], $this->check([FactoryVarsControlRenderer::class], [$plinkSite]));
	}

	/** Two creation paths on one class give CONTROL_OTHER, which claims nothing. */
	public function testSilentWhenTheOnlyLinkedRendererProvesControlOther(): void
	{
		self::assertSame([], $this->check([FactoryVarsDisagreeingControl::class], [self::CONTROL_SITE]));
	}

	public function testSilentWhenTheOnlyLinkedRendererHasNoObservedCreateTemplateCall(): void
	{
		self::assertSame([], $this->check([FactoryVarsVendorDefaultPresenter::class], [self::CONTROL_SITE]));
	}

	/** One renderer without CONTROL_NONE among several keeps the certain finding off; the weaker one stays. */
	public function testPossiblyUnavailableWhenOnlyOneOfSeveralLinkedRenderersProvesControlNone(): void
	{
		$renderers = [FactoryVarsStandaloneControl::class, FactoryVarsControlRenderer::class];

		$diagnostics = $this->check($renderers, [self::CONTROL_SITE]);

		self::assertCount(1, $diagnostics);
		self::assertSame(ProviderAvailabilityChecker::POSSIBLY_IDENTIFIER, $diagnostics[0]->getIdentifier());
		self::assertSame(3, $diagnostics[0]->getLatteLine());
		self::assertStringContainsString(
			'renderer ' . FactoryVarsStandaloneControl::class . ' creates',
			$diagnostics[0]->getMessage() . ' | ' . $diagnostics[0]->getTip(),
		);
		self::assertStringContainsString(
			'might be undefined',
			$diagnostics[0]->getMessage() . ' | ' . $diagnostics[0]->getTip(),
		);
	}

	public function testSilentWhenTheTemplateHasNoProviderMacroSites(): void
	{
		self::assertSame([], $this->check([FactoryVarsStandaloneControl::class], []));
	}

	public function testDisabledFlagStaysSilentEvenWhenEveryConditionOtherwiseReports(): void
	{
		self::assertSame([], $this->check([FactoryVarsStandaloneControl::class], [self::CONTROL_SITE], false));
	}

	/**
	 * @param list<string> $rendererClasses
	 * @param list<array{macro: string, provider: string, line: int}> $sites
	 * @param array<string, string> $otherTemplates
	 * @return list<Diagnostic>
	 */
	private function check(
		array $rendererClasses,
		array $sites,
		bool $enabled = true,
		array $otherTemplates = [],
		string $checked = self::TemplateRel
	): array
	{
		$dir = $this->scratchDir();

		try {
			$root = $dir . '/templates';
			FileSystem::write($root . '/' . self::TemplateRel, "{control foo}\n");
			foreach ($otherTemplates as $relativePath => $source) {
				FileSystem::write($root . '/' . $relativePath, $source);
			}

			$store = $this->store($dir, $rendererClasses);
			$index = new TemplateEdgeIndex(
				new LatteUniverse([$root], $root),
				TestAdapter::accessor(),
				null,
				$store,
				true,
			);
			$checker = new ProviderAvailabilityChecker(
				new FixtureRecordSourceContainer($this->recordSource($dir)),
				$store,
				$index,
				new TemplateNeighbourhood($index, new LatteUniverse([$root], $root)),
				$enabled,
				new RenderTimeCustoms(
					new FixtureRecordSourceContainer($this->recordSource($dir)),
					new TemplateNeighbourhood(
						new TemplateEdgeIndex(
							new LatteUniverse([$root], $root),
							TestAdapter::accessor(),
							null,
							$store,
							true,
						),
						new LatteUniverse([$root], $root),
					),
					new OutsideTemplateWrites($dir . '/outside', true, true),
					false,
				),
			);

			return $checker->check($checked, $sites);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @param list<string> $rendererClasses
	 */
	private function store(string $dir, array $rendererClasses): DiscoveryStore
	{
		$store = new DiscoveryStore($dir . '/store');
		$store->replaceWith(
			$rendererClasses === []
				? []
				: [
					self::TemplateRel => array_map(
						static fn (string $className): array => [
							'class' => $className,
							'view' => 'default',
							'kind' => CandidatePath::KIND_FORMULA,
							'certainty' => Certainty::HAPPENS,
						],
						$rendererClasses,
					),
				],
			$rendererClasses,
			[],
		);

		return $store;
	}

	private function recordSource(string $dir): DiscoveryRecordSource
	{
		/** @var Parser $parser */
		$parser = self::getContainer()->getService('currentPhpVersionRichParser');

		$appRoot = realpath(self::AppFixtureDir);
		self::assertNotFalse($appRoot);

		$templateFactoryDefault = new TemplateFactoryDefaultResolver(null);
		$discoveryResolver = new DiscoveryResolver(null, [], $appRoot);

		return new DiscoveryRecordSource(
			new PhpFactsCache(new LatteAnalysisCache($dir . '/cache'), $templateFactoryDefault, $discoveryResolver, []),
			new RenderFactsAssembler(
				self::createReflectionProvider(),
				new MethodSummaries($parser),
				[$appRoot],
				$templateFactoryDefault,
				$discoveryResolver,
				ScopeValueTypers::create(self::getContainer()),
			),
		);
	}

	private function scratchDir(): string
	{
		return TempDirectory::path('latte-provider-availability');
	}

}
