<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Includes;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Compile\ProjectRelativePath;
use OriPhpstan\Nette\Latte\Includes\CapturedOverlay;
use OriPhpstan\Nette\Latte\Includes\ContextResolver;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Version\Latte2\DeclarationScanner;
use OriPhpstan\Nette\Latte\Version\Latte2\LatteCompiler;
use PHPStan\Testing\PHPStanTestCase;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\PipelineFactory;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_keys;
use function array_map;
use function dirname;
use function preg_match;
use function sha1_file;
use function trim;
use const PHP_BINARY;

/**
 * @group latte2
 */
final class ContextResolverTest extends BaseTestCase
{

	/** Classes are asked of PHPStan's reflection, which its container provides. */
	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();

		PHPStanTestCase::getContainer();
	}

	public function testASharedPartialGetsTheUnionOfItsIncludeSites(): void
	{
		$context = $this->resolver()->contextFor($this->rel('partial.latte'));

		// partial.latte declares `{varType int $extra}`, so the declared type wins on every edge, though
		// other-root.latte provides it as a string; count and title only root.latte and third-root.latte pass.
		self::assertSame(['count' => 'int', 'extra' => 'int', 'title' => 'string'], $context->getVars());
		self::assertSame(['count', 'title'], array_keys($context->getMaybe()));
		self::assertSame(
			[
				'count' => [[$this->rel('other-root.latte'), 2, $this->rel('partial.latte')]],
				'title' => [[$this->rel('other-root.latte'), 2, $this->rel('partial.latte')]],
			],
			$context->getOmitted(),
		);
	}

	public function testRootContextForUnincludedFile(): void
	{
		$context = $this->resolver()->contextFor($this->rel('root.latte'));

		self::assertSame(['count' => 'int', 'title' => 'string'], $context->getVars());
	}

	public function testLayoutSeesChildParamsAndTopLevelVars(): void
	{
		$context = $this->resolver()->contextFor($this->rel('@layout.latte'));

		self::assertArrayHasKey('childVar', $context->getVars());
	}

	public function testCycleTerminates(): void
	{
		$resolver = $this->resolver();
		$resolver->contextFor($this->rel('cycle-a.latte'));

		self::assertNotSame([], $resolver->cutCycleEdges());
	}

	public function testSandboxOnlySeesExplicitArgsNotIncluderVars(): void
	{
		$context = $this->resolver()->contextFor($this->rel('blocks.latte'));

		self::assertSame("'x'", $context->getVars()['label']);
		self::assertArrayNotHasKey('secret', $context->getVars());
	}

	public function testIncludeDoesNotLeakIncluderTopLevelVars(): void
	{
		$context = $this->resolver()->contextFor($this->rel('leak-check-target.latte'));

		self::assertArrayNotHasKey('localOnly', $context->getVars());
	}

	public function testExpandOpensContextFillingUnprovidedDeclaredVarsAsMixed(): void
	{
		$context = $this->resolver()->contextFor($this->rel('expand-target.latte'));

		self::assertSame('int', $context->getVars()['known']);
		self::assertSame('mixed', $context->getVars()['other']);
	}

	public function testChainProvenanceRecorded(): void
	{
		$context = $this->resolver()->contextFor($this->rel('@layout.latte'));

		self::assertSame([$this->rel('child.latte')], $context->getChain());
	}

	public function testDeepChainIsCutAtDepthCapAndRecorded(): void
	{
		// chain-0 includes chain-1 includes chain-2 ... includes chain-19 (root, no include):
		// resolving the deepest target (chain-19) requires walking 20 levels of incoming edges,
		// past the depth cap.
		$dir = TempDirectory::path('latte-context-resolver-test');

		for ($i = 0; $i < 20; $i++) {
			$content = $i === 19 ? "Root.\n" : "{include 'chain-" . ($i + 1) . ".latte'}\n";
			FileSystem::write($dir . '/chain-' . $i . '.latte', $content);
		}

		$universe = new LatteUniverse([$dir], $dir);
		$resolver = new ContextResolver(
			new TemplateEdgeIndex($universe, TestAdapter::accessor()),
			$universe,
			new CapturedOverlay(new SiteScopeStore($dir . '/__absent_sitescope_store__'), true),
		);

		$resolver->contextFor('chain-19.latte');

		// A straight, non-cyclic chain: the cut belongs in depthCapCuts(), never cutCycleEdges()
		// (see Important 3 - a depth-cap cut reported as orisai.nette.latte.includeCycle would be
		// worker/traversal-order-dependent).
		self::assertNotSame([], $resolver->depthCapCuts());
		self::assertSame([], $resolver->cutCycleEdges());

		FileSystem::delete($dir);
	}

	public function testCycleMemberContextsAreCallOrderIndependent(): void
	{
		$resolverA = $this->resolver();
		$resolverA->contextFor($this->rel('cycle-a.latte'));
		$viaAFirst = $resolverA->contextFor($this->rel('cycle-b.latte'));

		$resolverB = $this->resolver();
		$viaFresh = $resolverB->contextFor($this->rel('cycle-b.latte'));

		self::assertEquals($viaFresh, $viaAFirst);
	}

	public function testCutCycleEdgesStableAcrossRepeatedCalls(): void
	{
		$resolver = $this->resolver();
		$resolver->contextFor($this->rel('cycle-a.latte'));
		$first = $resolver->cutCycleEdges();
		$resolver->contextFor($this->rel('cycle-a.latte'));

		self::assertSame($first, $resolver->cutCycleEdges());
	}

	public function testTargetDeclaredTypeOverridesProvidedType(): void
	{
		self::assertSame('int', $this->resolver()->contextFor($this->rel('partial.latte'))->getVars()['extra']);
	}

	// Provenance (consumed by dumpLatteVarOrigin) tests below - each pins one label the resolver
	// can emit, reusing the SAME fixtures/values the matching non-provenance test above already
	// pins, so a provenance regression can never hide behind a type-only assertion passing.

	public function testDeclaredVarTypeProvenanceRecordsTheDeclaringLine(): void
	{
		$context = $this->resolver()->contextFor($this->rel('root.latte'));

		self::assertSame('declared:varType@2', $context->getProvenance()['count']);
		self::assertSame('declared:varType@3', $context->getProvenance()['title']);
	}

	public function testClosedIncludeDeclaredTargetVarProvenanceWinsOverProvidedArg(): void
	{
		// partial.latte declares {varType int $extra} at line 3 AND receives it as an arg from
		// root.latte - testTargetDeclaredTypeOverridesProvidedType above pins that the declared
		// type wins; this pins that its provenance says so too, never "arg:...".
		$context = $this->resolver()->contextFor($this->rel('partial.latte'));

		self::assertSame('declared:varType@3', $context->getProvenance()['extra']);
	}

	public function testOpenIncludeProvenanceDistinguishesNamedArgFromDefaultMixed(): void
	{
		$context = $this->resolver()->contextFor($this->rel('expand-target.latte'));

		// 'known' is named at the call site (expand-site.latte: `known => 1`) - the open branch's
		// own declared-type-wins rule applies, so its provenance is the target's OWN declaration,
		// not an "arg:" label.
		self::assertSame('declared:varType@2', $context->getProvenance()['known']);
		self::assertSame('default:mixed', $context->getProvenance()['other']);
	}

	public function testLayoutInheritsChildsTopLevelVarProvenance(): void
	{
		$context = $this->resolver()->contextFor($this->rel('@layout.latte'));

		self::assertSame('topLevel:' . $this->rel('child.latte'), $context->getProvenance()['childVar']);
	}

	public function testSandboxArgProvenanceRecordsIncluderAndLine(): void
	{
		$context = $this->resolver()->contextFor($this->rel('blocks.latte'));

		self::assertSame('arg:' . $this->rel('sandbox-parent.latte') . '#3', $context->getProvenance()['label']);
	}

	public function testTemplateTypePropertyProvenance(): void
	{
		$dir = $this->isolatedDir('provenance-templatetype');
		FileSystem::write(
			$dir . '/root.latte',
			"{templateType Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Fixtures\\Support\\FixtureTemplate}\n",
		);

		try {
			$context = $this->isolatedResolver($dir, $this->emptyStore($dir))->contextFor('root.latte');

			self::assertSame('declared:templateType', $context->getProvenance()['title']);
			self::assertSame('declared:templateType', $context->getProvenance()['count']);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testParametersProvenanceRecordsTheDeclaringLine(): void
	{
		$dir = $this->isolatedDir('provenance-parameters');
		FileSystem::write($dir . '/target.latte', "{parameters string \$name}\n{\$name}\n");

		try {
			$context = $this->isolatedResolver($dir, $this->emptyStore($dir))->contextFor('target.latte');

			self::assertSame('declared:parameters@1', $context->getProvenance()['name']);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testTheChainNamesTheIncludersOfEveryHop(): void
	{
		$chain = $this->resolver()->contextFor($this->rel('blocks.latte'))->getChain();

		self::assertContains($this->rel('deep-root.latte'), $chain);
		self::assertContains($this->rel('importer.latte'), $chain);
	}

	public function testIncluderOfUnknownTemplateTypeFileGetsNoUnknownTypeDiagnostic(): void
	{
		// orisai.nette.latte.unknownType belongs solely to the file that DECLARES the bad templateType, reported
		// when THAT file's own DeclarationInjector runs; a consumer only reaching the declaration
		// through ContextResolver/DeclaredVarsResolver must never re-report it (see
		// DeclaredVarsResolver::forFile()'s degrade-to-no-vars catch).
		self::assertSame(
			['orisai.nette.latte.unknownType'],
			$this->diagnosticIdsFor('unknown-templatetype-target.latte'),
		);
		self::assertNotContains(
			'orisai.nette.latte.unknownType',
			$this->diagnosticIdsFor('unknown-templatetype-includer.latte'),
		);
	}

	public function testUndeclaredVarNarrowedFromStore(): void
	{
		$dir = $this->isolatedDir('narrow-undeclared');
		FileSystem::write($dir . '/includer.latte', "{varType stdClass|null \$x}\n{include 'target.latte'}\n");
		FileSystem::write($dir . '/target.latte', "hello\n");

		try {
			$store = $this->emptyStore($dir);
			$this->seedSoleSiteEntry($store, $dir, 'includer.latte', ['x' => 'stdClass'], []);

			$targetContext = $this->isolatedResolver($dir, $store)->contextFor('target.latte');

			self::assertSame('stdClass', $targetContext->getVars()['x']);
			self::assertSame(
				'captured:includer.latte#2',
				$targetContext->getProvenance()['x'],
				'the store overlay must relabel provenance too, not just the type',
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDeclaredVarNotOverriddenByStorePerVariablePin(): void
	{
		$dir = $this->isolatedDir('narrow-declared-pin');
		FileSystem::write($dir . '/includer.latte', "{varType stdClass|null \$x}\n{include 'target.latte'}\n");
		FileSystem::write($dir . '/target.latte', "{varType stdClass \$x}\nhello\n");

		try {
			$store = $this->emptyStore($dir);
			// A deliberately wrong captured type: even an entry that disagrees with the target's
			// own declaration must never win - declarations are pinned per variable by construction
			// (the overlay runs strictly before the declared-target merge in buildEdgeContext).
			$this->seedSoleSiteEntry($store, $dir, 'includer.latte', ['x' => 'array'], []);

			$targetContext = $this->isolatedResolver($dir, $store)->contextFor('target.latte');

			self::assertSame('stdClass', $targetContext->getVars()['x']);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testParametersTargetBodyUnchangedByStore(): void
	{
		$dir = $this->isolatedDir('narrow-parameters');
		FileSystem::write(
			$dir . '/includer.latte',
			"{varType string \$y}\n{include 'target.latte', name => \$y . '!'}\n",
		);
		FileSystem::write($dir . '/target.latte', "{parameters string \$name}\n{\$name}\n");

		try {
			$store = $this->emptyStore($dir);
			$this->seedSoleSiteEntry(
				$store,
				$dir,
				'includer.latte',
				[],
				['name' => 'non-falsy-string'],
			);

			$targetContext = $this->isolatedResolver($dir, $store)->contextFor('target.latte');

			// {parameters}'s own declared type wins - the captured arg never reaches the body as an
			// override, exactly as it never did for a plain {varType} declaration (see
			// testDeclaredVarNotOverriddenByStorePerVariablePin above).
			self::assertSame('string', $targetContext->getVars()['name']);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testCapturedArgOverridesArgTyperMixedForCompoundExpression(): void
	{
		$dir = $this->isolatedDir('narrow-compound-arg');
		FileSystem::write(
			$dir . '/includer.latte',
			"{varType string \$y}\n{include 'target.latte', name => \$y . '!'}\n",
		);
		FileSystem::write($dir . '/target.latte', "hello\n");

		try {
			$store = $this->emptyStore($dir);
			$resolverBefore = $this->isolatedResolver($dir, $store);
			// Baseline: $y . '!' is a compound expression (not a single token), so ArgTyper
			// classifies it 'mixed' - confirm that BEFORE seeding the store, to prove what follows
			// is really an override rather than a coincidence.
			self::assertSame('mixed', $resolverBefore->contextFor('target.latte')->getVars()['name']);

			$this->seedSoleSiteEntry(
				$store,
				$dir,
				'includer.latte',
				[],
				['name' => 'non-falsy-string'],
			);

			$targetContext = $this->isolatedResolver($dir, $store)->contextFor('target.latte');

			self::assertSame('non-falsy-string', $targetContext->getVars()['name']);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testShaMismatchSliceIsIgnored(): void
	{
		$dir = $this->isolatedDir('narrow-sha-mismatch');
		FileSystem::write($dir . '/includer.latte', "{varType stdClass|null \$x}\n{include 'target.latte'}\n");
		FileSystem::write($dir . '/target.latte', "hello\n");

		try {
			$store = $this->emptyStore($dir);
			$this->seedSoleSiteEntry(
				$store,
				$dir,
				'includer.latte',
				['x' => 'stdClass'],
				[],
				'0000000000000000000000000000000000dead',
			);

			$targetContext = $this->isolatedResolver($dir, $store)->contextFor('target.latte');

			self::assertSame('stdClass|null', $targetContext->getVars()['x']);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testGarbageTypeStringInStoreDoesNotCrashResolver(): void
	{
		$dir = $this->isolatedDir('narrow-garbage');
		FileSystem::write($dir . '/includer.latte', "{varType stdClass|null \$x}\n{include 'target.latte'}\n");
		FileSystem::write($dir . '/target.latte', "hello\n");

		try {
			$store = $this->emptyStore($dir);
			$this->seedSoleSiteEntry(
				$store,
				$dir,
				'includer.latte',
				['x' => '~~~not a valid type~~~'],
				[],
			);

			// ContextResolver never parses the captured string - it is a raw, opaque replacement.
			// The garbage-string degradation itself happens downstream, where the type STRING is
			// finally turned into a Type object (verified separately: DeclarationInjector's
			// PHPDoc-emission path degrades via PHPStan's own tolerant @param tag parser, never a
			// crash).
			$targetContext = $this->isolatedResolver($dir, $store)->contextFor('target.latte');

			self::assertSame('~~~not a valid type~~~', $targetContext->getVars()['x']);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testOpenContextUnaffectedWithoutCapture(): void
	{
		// Parity check: an empty store must reproduce testExpandOpensContextFillingUnprovidedDeclaredVarsAsMixed's
		// result exactly, proving the overlay is a true no-op absent any capture.
		$context = $this->resolverWithStore($this->emptyStore($this->treeDir()))
			->contextFor($this->rel('expand-target.latte'));

		self::assertSame('int', $context->getVars()['known']);
		self::assertSame('mixed', $context->getVars()['other']);
	}

	public function testOpenContextArgOverlaidWhenCaptureExists(): void
	{
		$dir = $this->isolatedDir('narrow-open-capture');
		FileSystem::write(
			$dir . '/includer.latte',
			"{varType string \$y}\n{include 'target.latte', name => \$y . '!', (expand) \$rest}\n",
		);
		FileSystem::write($dir . '/target.latte', "{varType int \$known}\nhello\n");

		try {
			$store = $this->emptyStore($dir);
			$this->seedSoleSiteEntry(
				$store,
				$dir,
				'includer.latte',
				[],
				['name' => 'non-falsy-string'],
			);

			$targetContext = $this->isolatedResolver($dir, $store)->contextFor('target.latte');
			$vars = $targetContext->getVars();

			self::assertSame('non-falsy-string', $vars['name'], 'captured arg must overlay namedKeys under $open too');
			// 'known' is declared but never named at the call site - the $open branch's own
			// declared-overlay semantics (fall back to 'mixed' when not in namedKeys) stay untouched.
			self::assertSame('mixed', $vars['known']);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testStoreKeyRoundTripsThroughTheInjectorsAnchor(): void
	{
		$dir = $this->isolatedDir('narrow-roundtrip');
		FileSystem::write($dir . '/includer.latte', "{varType stdClass|null \$x}\n{include 'target.latte'}\n");
		FileSystem::write($dir . '/target.latte', "hello\n");

		try {
			$source = FileSystem::read($dir . '/includer.latte');
			$compiled = (new LatteCompiler())->compile($source, 'LatteTpl_roundtrip_test');
			$declarations = (new DeclarationScanner())->scan($source);
			$context = PipelineFactory::createContextResolver($dir)->contextFor('includer.latte');

			$dump = PipelineFactory::create($dir)->dump($compiled, $declarations, $context, 'includer.latte');

			// The anchor EdgeAnchorInjector actually emits, not a hand-derived guess - proves
			// ContextResolver's consume-side key construction (includerRel#latteLine#rawTarget) is byte-identical to
			// what the injector embeds at capture time.
			if (preg_match(
				'~Helpers::edgeScope\(\'(includer\.latte#\d+#target\.latte)\'~',
				$dump,
				$m,
			) !== 1) {
				self::fail('fixture must produce a real anchor: ' . $dump);
			}

			$store = new SiteScopeStore($dir . '/roundtrip-store.php');
			$sha = (string) sha1_file($dir . '/includer.latte');
			$store->replaceForIncluders(
				['includer.latte'],
				[$m[1] => ['sha' => $sha, 'vars' => ['x' => 'stdClass'], 'args' => []]],
			);

			$targetContext = PipelineFactory::createContextResolver($dir, $store)->contextFor('target.latte');

			self::assertSame('stdClass', $targetContext->getVars()['x']);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** A real capture narrows a cold analysis of a later spawn and removes the nullability error. */
	public function testEndToEndNarrowingRemovesNullabilityErrorAfterRealCapture(): void
	{
		// Run 2 uses a fresh tmpDir and result cache, so it measures the narrowing of a cold analysis, not result cache
		// invalidation on a store change.
		$projectRoot = dirname(__DIR__, 4);
		$run1Dir = TempDirectory::path('latte-narrowing-e2e-run1');
		$run2Dir = TempDirectory::path('latte-narrowing-e2e-run2');
		FileSystem::createDir($run1Dir);
		FileSystem::createDir($run2Dir);

		try {
			$storeDir = $run1Dir . '/store';
			SiteScopeStore::bootstrap($storeDir, []);

			$run1 = $this->spawnPhpstan($projectRoot, $this->writeE2eWrapperConfig($run1Dir, $storeDir));
			self::assertStringContainsString(
				'Includes/Fixtures/NarrowingConsume/narrowing-target.latte:1:Cannot call method getMessage() on '
				. 'Exception|null. [identifier=method.nonObject]',
				$run1->getOutput(),
				'run 1 (empty store) must report the wide-type nullability error: '
				. $run1->getOutput() . $run1->getErrorOutput(),
			);

			$run2 = $this->spawnPhpstan($projectRoot, $this->writeE2eWrapperConfig($run2Dir, $storeDir));
			self::assertSame(
				'',
				trim($run2->getOutput()),
				'run 2 (store captured by run 1) must narrow $x to Exception and report zero errors: '
				. $run2->getOutput() . $run2->getErrorOutput(),
			);
		} finally {
			FileSystem::delete($run1Dir);
			FileSystem::delete($run2Dir);
		}
	}

	private function spawnPhpstan(string $projectRoot, string $configPath): Process
	{
		$process = new Process(
			[
				PHP_BINARY,
				$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
				'analyse',
				'--no-progress',
				'--level=8',
				'--error-format=raw',
				'-v',
				'-c',
				$configPath,
			],
			$projectRoot,
		);
		$process->setTimeout(120.0);
		$process->run();

		return $process;
	}

	private function writeE2eWrapperConfig(string $scratchDir, string $storeDir): string
	{
		$configPath = $scratchDir . '/wrapper.neon';
		FileSystem::write(
			$configPath,
			Neon::encode(
				[
					'includes' => [__DIR__ . '/../Integration/Fixtures/integration.neon'],
					'parameters' => [
						'tmpDir' => $scratchDir,
						'fileExtensions' => ['php', 'latte'],
						'orisai' => ['nette' => [
							'latte' => [
								'enabled' => true,
								'narrowing' => ['storePath' => $storeDir],
							],
						]],
						'paths!' => [dirname(__DIR__, 3) . '/Unit/Latte/Includes/Fixtures/NarrowingConsume'],
					],
				],
				true,
			),
		);

		return $configPath;
	}

	private function isolatedDir(string $prefix): string
	{
		return TempDirectory::path('latte-context-resolver-' . $prefix);
	}

	private function isolatedResolver(string $dir, SiteScopeStore $store): ContextResolver
	{
		$universe = new LatteUniverse([$dir], $dir);
		$index = new TemplateEdgeIndex($universe, TestAdapter::accessor());

		return new ContextResolver($index, $universe, new CapturedOverlay($store, true));
	}

	/**
	 * @param array<string, string> $vars
	 * @param array<string, string> $args
	 */
	private function seedSoleSiteEntry(
		SiteScopeStore $store,
		string $dir,
		string $includerBasename,
		array $vars,
		array $args,
		?string $sha = null
	): void
	{
		$universe = new LatteUniverse([$dir], $dir);
		$index = new TemplateEdgeIndex($universe, TestAdapter::accessor());
		$sites = $index->outgoingSites($includerBasename);
		self::assertNotSame([], $sites, 'fixture must declare at least one outgoing site');
		$site = $sites[0];

		$key = SiteScopeStore::key($includerBasename, $site->getLatteLine(), $site->getRawTarget());
		$actualSha = $sha ?? (string) sha1_file($dir . '/' . $includerBasename);

		$store->replaceForIncluders(
			[$includerBasename],
			[$key => ['sha' => $actualSha, 'vars' => $vars, 'args' => $args]],
		);
	}

	/**
	 * @return array<string>
	 */
	private function diagnosticIdsFor(string $basename): array
	{
		$source = FileSystem::read($this->treeDir() . '/' . $basename);
		$compiled = (new LatteCompiler())->compile($source, 'LatteTpl_test');
		$declarations = (new DeclarationScanner())->scan($source);
		$pipeline = PipelineFactory::create();
		$pipeline->process($compiled, $declarations, $this->resolver()->contextFor($this->rel($basename)));

		return array_map(static fn (Diagnostic $d): string => $d->getIdentifier(), $pipeline->getDiagnostics());
	}

	private function resolver(): ContextResolver
	{
		return $this->resolverWithStore($this->emptyStore($this->treeDir()));
	}

	private function resolverWithStore(SiteScopeStore $store): ContextResolver
	{
		$universe = new LatteUniverse([$this->treeDir()], dirname(__DIR__, 3));
		$index = new TemplateEdgeIndex($universe, TestAdapter::accessor());

		return new ContextResolver($index, $universe, new CapturedOverlay($store, true));
	}

	private function emptyStore(string $dir): SiteScopeStore
	{
		return new SiteScopeStore($dir . '/__absent_sitescope_store__');
	}

	private function treeDir(): string
	{
		return dirname(__DIR__, 3) . '/Unit/Latte/Includes/Fixtures/tree';
	}

	private function rel(string $basename): string
	{
		return ProjectRelativePath::relativize(dirname(__DIR__, 3), $this->treeDir() . '/' . $basename);
	}

}
