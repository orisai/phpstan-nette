<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Compile\ProjectRelativePath;
use OriPhpstan\Nette\Latte\Includes\CapturedOverlay;
use OriPhpstan\Nette\Latte\Includes\ContextResolver;
use OriPhpstan\Nette\Latte\Includes\IncludeContractChecker;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\SiteScopeStore;
use OriPhpstan\Nette\Latte\Includes\TemplateContext;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use function array_filter;
use function array_map;
use function array_merge;
use function array_values;
use function dirname;
use function sha1_file;

/**
 * @group latte2
 */
final class IncludeContractCheckerTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private ?LatteUniverse $universe = null;

	private ?TemplateEdgeIndex $index = null;

	private ?CapturedOverlay $capturedOverlay = null;

	private ?ContextResolver $contextResolver = null;

	private ?IncludeContractChecker $checker = null;

	public function testTypeMismatchReportedAtSite(): void
	{
		$diagnostics = $this->checker()->check($this->rel('other-root.latte'), $this->contextsFor('other-root.latte'));
		$ids = array_map(static fn (Diagnostic $d): string => $d->getIdentifier(), $diagnostics);

		self::assertContains('orisai.nette.latte.includeTypeMismatch', $ids);
	}

	public function testCompatibleEdgeClean(): void
	{
		$ids = array_map(
			static fn (Diagnostic $d): string => $d->getIdentifier(),
			$this->checker()->check($this->rel('root.latte'), $this->contextsFor('root.latte')),
		);

		self::assertNotContains('orisai.nette.latte.includeTypeMismatch', $ids);
		self::assertNotContains('orisai.nette.latte.includeMissingVariable', $ids);
	}

	public function testMissingDeclaredVariableReported(): void
	{
		self::assertContains(
			'orisai.nette.latte.includeMissingVariable',
			$this->idsFor('strict-partial-includer.latte'),
		);
	}

	public function testDefaultSatisfiesMissingCheck(): void
	{
		self::assertNotContains(
			'orisai.nette.latte.includeMissingVariable',
			$this->idsFor('strict-partial-with-default-includer.latte'),
		);
	}

	public function testDynamicUnknownAndCycleDiagnostics(): void
	{
		self::assertContains('orisai.nette.latte.dynamicInclude', $this->idsFor('dynamic.latte'));
		self::assertContains('orisai.nette.latte.unknownInclude', $this->idsFor('missing.latte'));
		self::assertContains(
			'orisai.nette.latte.includeCycle',
			array_merge($this->idsFor('cycle-a.latte'), $this->idsFor('cycle-b.latte')),
		);
	}

	/** A chain deeper than the depth cap reports no includeCycle from any member; only an on-stack cycle does. */
	public function testDeepNonCyclicChainReportsNoIncludeCycleFromAnyMember(): void
	{
		$dir = TempDirectory::path('latte-cap-cycle-test');

		for ($i = 0; $i < 20; $i++) {
			$content = $i === 19 ? "Root.\n" : "{include 'chain-" . ($i + 1) . ".latte'}\n";
			FileSystem::write($dir . '/chain-' . $i . '.latte', $content);
		}

		try {
			$universe = new LatteUniverse([$dir], $dir);
			$index = new TemplateEdgeIndex($universe, TestAdapter::accessor());
			$capturedOverlay = new CapturedOverlay(new SiteScopeStore($dir . '/__absent_sitescope_store__'), true);
			$resolver = new ContextResolver(
				$index,
				$universe,
				$capturedOverlay,
			);
			$checker = new IncludeContractChecker(
				$index,
				$universe,
				$resolver,
				self::getContainer()->getByType(TypeStringResolver::class),
				$capturedOverlay,
			);

			// Matches how LatteRoutingParser actually drives resolution: the deepest target's
			// incoming-edge walk pulls the recursion through every ancestor, discovering the cut.
			$resolver->contextsFor('chain-19.latte');

			self::assertNotSame([], $resolver->depthCapCuts());
			self::assertSame([], $resolver->cutCycleEdges());

			for ($i = 0; $i < 20; $i++) {
				$rel = 'chain-' . $i . '.latte';
				$ids = array_map(
					static fn (Diagnostic $d): string => $d->getIdentifier(),
					$checker->check($rel, $resolver->contextsFor($rel)),
				);

				self::assertNotContains(
					'orisai.nette.latte.includeCycle',
					$ids,
					"$rel must not report includeCycle for a depth-cap cut",
				);
			}
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDynamicSandboxReportsDynamicInclude(): void
	{
		self::assertContains('orisai.nette.latte.dynamicInclude', $this->idsFor('dynamic-sandbox.latte'));
	}

	public function testDynamicExtendsReportsDynamicExtends(): void
	{
		$ids = $this->idsFor('dynamic-extends.latte');

		self::assertContains('orisai.nette.latte.dynamicExtends', $ids);
		self::assertNotContains('orisai.nette.latte.dynamicInclude', $ids);
	}

	public function testUnknownIncludeIsAMissingTargetNotOneOutsidePaths(): void
	{
		$missingMessage = $this->unknownIncludeMessageFor('missing.latte');
		self::assertStringContainsString(
			"'Unit/Latte/Includes/Fixtures/tree/nope.latte' does not exist.",
			$missingMessage,
		);

		self::assertNotContains(
			'orisai.nette.latte.unknownInclude',
			$this->idsFor('exists-outside-paths-includer.latte'),
		);
	}

	private function unknownIncludeMessageFor(string $basename): string
	{
		$diagnostics = $this->checker()->check($this->rel($basename), $this->contextsFor($basename));
		$unknownInclude = array_values(array_filter(
			$diagnostics,
			static fn (Diagnostic $d): bool => $d->getIdentifier() === 'orisai.nette.latte.unknownInclude',
		));

		self::assertCount(1, $unknownInclude, "expected exactly one orisai.nette.latte.unknownInclude for $basename");

		return $unknownInclude[0]->getMessage();
	}

	public function testUnknownBlockReported(): void
	{
		self::assertContains('orisai.nette.latte.unknownBlock', $this->idsFor('unknown-block-includer.latte'));
	}

	/** A file with no modelled incoming edge cannot be proven standalone, so its unknown block stays silent. */
	public function testUnknownBlockSuppressedForZeroIncomingEdgeFile(): void
	{
		$dir = $this->isolatedDir('latte-unknown-block-orphan');
		FileSystem::write($dir . '/orphan.latte', "{include #ghost}\n");

		try {
			self::assertNotContains('orisai.nette.latte.unknownBlock', $this->isolatedIdsFor($dir, 'orphan.latte'));
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testUnknownBlockStillReportedForGraphConnectedFile(): void
	{
		$dir = $this->isolatedDir('latte-unknown-block-connected');
		FileSystem::write($dir . '/connected.latte', "{include #ghost}\n");
		FileSystem::write($dir . '/connected-user.latte', "{include 'connected.latte'}\n");

		try {
			self::assertContains('orisai.nette.latte.unknownBlock', $this->isolatedIdsFor($dir, 'connected.latte'));
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * A file with an at-prefixed basename is never proven standalone, incoming edges or not: auto-layout discovery
	 * attaches extenders by convention.
	 */
	public function testUnknownBlockSuppressedForAtPrefixedBasename(): void
	{
		$dir = $this->isolatedDir('latte-unknown-block-at-prefix');
		FileSystem::write($dir . '/@layout.latte', "{include #ghost}\n");
		FileSystem::write($dir . '/page.latte', "{layout '@layout.latte'}\n");

		try {
			self::assertNotContains('orisai.nette.latte.unknownBlock', $this->isolatedIdsFor($dir, '@layout.latte'));
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** The same unresolved block in a file with a regular basename and a modelled includer edge is still reported. */
	public function testUnknownBlockStillReportedForRegularBasenameWithIncomingEdge(): void
	{
		$dir = $this->isolatedDir('latte-unknown-block-regular-basename');
		FileSystem::write($dir . '/layout.latte', "{include #ghost}\n");
		FileSystem::write($dir . '/page.latte', "{layout 'layout.latte'}\n");

		try {
			self::assertContains('orisai.nette.latte.unknownBlock', $this->isolatedIdsFor($dir, 'layout.latte'));
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** The layout-slot idiom {ifset #slot}{include #slot}{/ifset} is silent once an extender declares the block. */
	public function testUnknownBlockNotReportedWhenExtenderDeclaresSlot(): void
	{
		$dir = $this->isolatedDir('latte-slot-checker');
		FileSystem::write($dir . '/layout.latte', "{ifset #slot}{include #slot}{/ifset}\n");
		FileSystem::write($dir . '/page.latte', "{layout 'layout.latte'}\n{block slot}x{/block}\n");

		try {
			self::assertNotContains('orisai.nette.latte.unknownBlock', $this->isolatedIdsFor($dir, 'layout.latte'));
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testUnknownBlockStillReportedWhenNoExtenderDeclaresSlot(): void
	{
		$dir = $this->isolatedDir('latte-slot-checker-negative');
		FileSystem::write($dir . '/layout.latte', "{ifset #slot}{include #slot}{/ifset}\n");
		FileSystem::write($dir . '/page.latte', "{layout 'layout.latte'}\n{block other}x{/block}\n");

		try {
			self::assertContains('orisai.nette.latte.unknownBlock', $this->isolatedIdsFor($dir, 'layout.latte'));
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testEmbedBlockModeUnknownBlockReportedButReachableBlockClean(): void
	{
		$diagnostics = $this->checker()->check(
			$this->rel('embed-block-includer.latte'),
			$this->contextsFor('embed-block-includer.latte'),
		);
		$unknownBlockDiagnostics = array_values(array_filter(
			$diagnostics,
			static fn (Diagnostic $d): bool => $d->getIdentifier() === 'orisai.nette.latte.unknownBlock',
		));

		self::assertCount(1, $unknownBlockDiagnostics);
		self::assertStringContainsString('missingBlock', $unknownBlockDiagnostics[0]->getMessage());
	}

	public function testMalformedDeclaredTypeSkipsMismatchCheckWithoutCrashing(): void
	{
		$ids = $this->idsFor('malformed-type-includer.latte');

		self::assertNotContains('orisai.nette.latte.includeTypeMismatch', $ids);
		self::assertNotContains('orisai.nette.latte.includeMissingVariable', $ids);
	}

	public function testMaybeAssignabilityIsNotReported(): void
	{
		self::assertNotContains(
			'orisai.nette.latte.includeTypeMismatch',
			$this->idsFor('maybe-mismatch-includer.latte'),
		);
	}

	/**
	 * A captured entry narrowing an argument to a type disjoint from the declared one turns a maybe into a definite
	 * mismatch.
	 */
	public function testNarrowedDisjointProvidedTypeNewlyReportsMismatch(): void
	{
		$scratchDir = $this->isolatedDir('narrowed-mismatch');
		FileSystem::createDir($scratchDir);

		try {
			$rel = $this->rel('maybe-mismatch-includer.latte');
			$context = $this->contextsFor('maybe-mismatch-includer.latte')[0];
			$site = $this->index()->outgoingSites($rel)[0];

			$key = SiteScopeStore::key($rel, $site->getLatteLine(), $site->getRawTarget(), $context->canonicalHash());
			$sha = (string) sha1_file($this->treeDir() . '/maybe-mismatch-includer.latte');

			$store = new SiteScopeStore($scratchDir . '/store.php');
			$store->replaceForIncluders([$rel], [$key => ['sha' => $sha, 'vars' => [], 'args' => ['v' => 'string']]]);

			$capturedOverlay = new CapturedOverlay($store, true);
			$resolver = new ContextResolver(
				$this->index(),
				$this->universe(),
				$capturedOverlay,
			);
			$checker = new IncludeContractChecker(
				$this->index(),
				$this->universe(),
				$resolver,
				self::getContainer()->getByType(TypeStringResolver::class),
				$capturedOverlay,
			);

			$ids = array_map(
				static fn (Diagnostic $d): string => $d->getIdentifier(),
				$checker->check($rel, $resolver->contextsFor($rel)),
			);

			self::assertContains('orisai.nette.latte.includeTypeMismatch', $ids);
		} finally {
			FileSystem::delete($scratchDir);
		}
	}

	/**
	 * A file entered with two contexts, one not passing a variable, stays silent on an include of a target declaring
	 * it.
	 */
	public function testVarMissingInOnlySomeContextsNotReported(): void
	{
		$ids = $this->idsFor('ambig-mid.latte');

		self::assertNotContains('orisai.nette.latte.includeTypeMismatch', $ids);
		self::assertNotContains('orisai.nette.latte.includeMissingVariable', $ids);
	}

	public function testVarMissingInSingleNonPassingContextIsReported(): void
	{
		self::assertContains('orisai.nette.latte.includeMissingVariable', $this->idsFor('ambig-mid-solo.latte'));
	}

	/** A {layout}/{extends} site sees the includer's top-level vars, as the context resolver builds them. */
	public function testLayoutSiteSeesIncluderTopLevelVars(): void
	{
		self::assertNotContains('orisai.nette.latte.includeMissingVariable', $this->idsFor('layout-drift-child.latte'));
	}

	/** A {sandbox} provides only its explicit args, so a type conflict of an includer-only variable is silent. */
	public function testSandboxSiteStaysSilentOnIncluderOnlyTypeConflict(): void
	{
		self::assertNotContains(
			'orisai.nette.latte.includeTypeMismatch',
			$this->idsFor('sandbox-drift-includer.latte'),
		);
	}

	// === Block input contracts (declared params without a default, union body {varType}s) ===

	public function testBlockBodyVarTypeMismatchReportedAtIncludeSite(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-mismatch');
		FileSystem::write($dir . '/target.latte', "{block item}\n{varType string \$label}\n{\$label}\n{/block}\n");
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n\n{include item, label: 1}\n");

		try {
			self::assertContains('orisai.nette.latte.includeTypeMismatch', $this->isolatedIdsFor($dir, 'user.latte'));
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testBlockBodyVarTypeMissingReportedAtIncludeSite(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-missing');
		FileSystem::write($dir . '/target.latte', "{block item}\n{varType string \$label}\n{\$label}\n{/block}\n");
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n\n{include item}\n");

		try {
			self::assertContains(
				'orisai.nette.latte.includeMissingVariable',
				$this->isolatedIdsFor($dir, 'user.latte'),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testBlockBodyVarTypeCompatibleStaysClean(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-compatible');
		FileSystem::write($dir . '/target.latte', "{block item}\n{varType string \$label}\n{\$label}\n{/block}\n");
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n\n{include item, label: 'ok'}\n");

		try {
			$ids = $this->isolatedIdsFor($dir, 'user.latte');

			self::assertNotContains('orisai.nette.latte.includeMissingVariable', $ids);
			self::assertNotContains('orisai.nette.latte.includeTypeMismatch', $ids);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * A same-file param-less block receives the whole scope at runtime, which the edge scope cannot see, so its body
	 * {varType} degrades.
	 */
	public function testSameFileParamlessBlockBodyVarTypeDegradesSilently(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-samefile-paramless');
		FileSystem::write(
			$dir . '/page.latte',
			"{block item}\n{varType string \$label}\n{\$label}\n{/block}\n\n{include item}\n",
		);

		try {
			$ids = $this->isolatedIdsFor($dir, 'page.latte');

			self::assertNotContains('orisai.nette.latte.includeMissingVariable', $ids);
			self::assertNotContains('orisai.nette.latte.includeTypeMismatch', $ids);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** An explicit argument of a definitely wrong type to a same-file param-less block is still reported. */
	public function testSameFileParamlessBlockBodyVarTypeMismatchReportedWhenArgExplicit(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-samefile-paramless-mismatch');
		FileSystem::write(
			$dir . '/page.latte',
			"{block item}\n{varType string \$label}\n{\$label}\n{/block}\n\n{include item, label: 1}\n",
		);

		try {
			self::assertContains('orisai.nette.latte.includeTypeMismatch', $this->isolatedIdsFor($dir, 'page.latte'));
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** A block with its own declared param never gets the scope fallback, so a missing own param is reported. */
	public function testSameFileBlockOwnParamMissingReported(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-samefile-ownparam');
		FileSystem::write(
			$dir . '/page.latte',
			"{define item, string \$label}\n{\$label}\n{/define}\n\n{include item}\n",
		);

		try {
			self::assertContains(
				'orisai.nette.latte.includeMissingVariable',
				$this->isolatedIdsFor($dir, 'page.latte'),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** A block's contract is its own params and its body {varType}s, never an imported file's top-level {varType}. */
	public function testImportedFileTopLevelVarTypeNeverJoinsBlockContract(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-f2');
		FileSystem::write(
			$dir . '/target.latte',
			"{varType int \$fileLevel}\n\n{block greet}\n{varType string \$name}\n{\$name}\n{/block}\n",
		);
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n\n{include greet, name: 'ok'}\n");

		try {
			$diagnostics = $this->isolatedDiagnosticsFor($dir, 'user.latte');

			// Positive control: the file-level check for $fileLevel DOES still fire (on the
			// {import} line, an unrelated pre-existing pathway) - proving the fixture is wired
			// correctly and this isn't just silence because nothing ran at all.
			self::assertContains(
				'orisai.nette.latte.includeMissingVariable',
				array_map(static fn (Diagnostic $d): string => $d->getIdentifier(), $diagnostics),
			);

			$atIncludeLine = array_values(array_filter(
				$diagnostics,
				static fn (Diagnostic $d): bool => $d->getLatteLine() === 3,
			));
			self::assertSame(
				[],
				$atIncludeLine,
				"the block include site (line 3) must carry zero diagnostics - \$fileLevel must never join greet's contract",
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** Two extenders declaring the same slot with different contracts stay silent. */
	public function testAmbiguousBlockOriginStaysSilent(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-ambiguous-origin');
		FileSystem::write($dir . '/layout.latte', "{ifset #slot}{include #slot}{/ifset}\n");
		FileSystem::write(
			$dir . '/page-a.latte',
			"{layout 'layout.latte'}\n{block slot}\n{varType string \$x}\n{\$x}\n{/block}\n",
		);
		FileSystem::write($dir . '/page-b.latte', "{layout 'layout.latte'}\n{block slot}ok{/block}\n");

		try {
			$ids = $this->isolatedIdsFor($dir, 'layout.latte');

			self::assertNotContains('orisai.nette.latte.includeMissingVariable', $ids);
			self::assertNotContains('orisai.nette.latte.includeTypeMismatch', $ids);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testDefaultedBlockParamIsNotRequired(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-default-param');
		FileSystem::write($dir . '/target.latte', "{define greet, string \$name = 'x'}\n{\$name}\n{/define}\n");
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n\n{include greet}\n");

		try {
			self::assertNotContains(
				'orisai.nette.latte.includeMissingVariable',
				$this->isolatedIdsFor($dir, 'user.latte'),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testUnresolvableBlockBodyVarTypeDegradesSilently(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-malformed-type');
		FileSystem::write($dir . '/target.latte', "{block item}\n{varType int| \$bad}\n{\$bad}\n{/block}\n");
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n\n{include item, bad: 1}\n");

		try {
			$ids = $this->isolatedIdsFor($dir, 'user.latte');

			self::assertNotContains('orisai.nette.latte.includeMissingVariable', $ids);
			self::assertNotContains('orisai.nette.latte.includeTypeMismatch', $ids);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** ArgTyper sees no positional argument, so own-param names are dropped from the contract on such an edge. */
	public function testPositionalBlockArgDegradesRatherThanFalselyReportingMissing(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-positional');
		FileSystem::write($dir . '/target.latte', "{define greet, string \$name}\n{\$name}\n{/define}\n");
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n\n{include greet, 'World'}\n");

		try {
			self::assertNotContains(
				'orisai.nette.latte.includeMissingVariable',
				$this->isolatedIdsFor($dir, 'user.latte'),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * The positional drop applies to the merged contract, so a body {varType} for an own param does not re-add the
	 * dropped name.
	 */
	public function testPositionalArgWithBodyVarTypeForOwnParamDoesNotFalselyReportMissingSameFile(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-positional-bodyvartype-samefile');
		FileSystem::write(
			$dir . '/page.latte',
			"{define greet, \$name}\n{varType string \$name}\n{\$name}\n{/define}\n\n{include greet, 'World'}\n",
		);

		try {
			self::assertNotContains(
				'orisai.nette.latte.includeMissingVariable',
				$this->isolatedIdsFor($dir, 'page.latte'),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testPositionalArgWithBodyVarTypeForOwnParamDoesNotFalselyReportMissingCrossFile(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-positional-bodyvartype-crossfile');
		FileSystem::write(
			$dir . '/target.latte',
			"{define greet, \$name}\n{varType string \$name}\n{\$name}\n{/define}\n",
		);
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n\n{include greet, 'World'}\n");

		try {
			self::assertNotContains(
				'orisai.nette.latte.includeMissingVariable',
				$this->isolatedIdsFor($dir, 'user.latte'),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** A named-argument edge to the same block stays checked: the drop applies to positional sites only. */
	public function testNamedArgWithBodyVarTypeForOwnParamStillReportsMismatch(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-named-bodyvartype-control');
		FileSystem::write(
			$dir . '/target.latte',
			"{define greet, \$name}\n{varType string \$name}\n{\$name}\n{/define}\n",
		);
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n\n{include greet, name: 123}\n");

		try {
			self::assertContains('orisai.nette.latte.includeTypeMismatch', $this->isolatedIdsFor($dir, 'user.latte'));
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * A cross-file block edge is checked against every context of its file, so a variable one includer provides stays
	 * silent.
	 */
	public function testBlockVarProvidedInOnlySomeIncluderContextsStaysSilent(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-ambig-context');
		FileSystem::write($dir . '/target.latte', "{block item}\n{varType string \$label}\n{\$label}\n{/block}\n");
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n{include item}\n");
		FileSystem::write($dir . '/parent-a.latte', "{varType string \$label}\n{include 'user.latte'}\n");
		FileSystem::write($dir . '/parent-b.latte', "{include 'user.latte'}\n");

		try {
			$ids = $this->isolatedIdsFor($dir, 'user.latte');

			self::assertNotContains('orisai.nette.latte.includeMissingVariable', $ids);
			self::assertNotContains('orisai.nette.latte.includeTypeMismatch', $ids);
		} finally {
			FileSystem::delete($dir);
		}
	}

	public function testBlockVarMissingInSingleNonProvidingContextIsReported(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-single-context');
		FileSystem::write($dir . '/target.latte', "{block item}\n{varType string \$label}\n{\$label}\n{/block}\n");
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n{include item}\n");
		FileSystem::write($dir . '/parent.latte', "{include 'user.latte'}\n");

		try {
			self::assertContains(
				'orisai.nette.latte.includeMissingVariable',
				$this->isolatedIdsFor($dir, 'user.latte'),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * A block with an own param never extracts an unmatched named argument, so it provides nothing to a body {varType}
	 * of that name.
	 */
	public function testUnmatchedNamedExtraNotProvidedToOwnParamBlock(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-f4-extra-not-provided');
		FileSystem::write(
			$dir . '/target.latte',
			"{define greet, string \$label}\n{varType string \$extra}\n{\$label}{\$extra}\n{/define}\n",
		);
		FileSystem::write(
			$dir . '/user.latte',
			"{import 'target.latte'}\n\n{include greet, label: 'hi', extra: 'x'}\n",
		);

		try {
			self::assertContains(
				'orisai.nette.latte.includeMissingVariable',
				$this->isolatedIdsFor($dir, 'user.latte'),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** A param-less block extracts an unmatched named argument, so the same edge stays clean. */
	public function testUnmatchedNamedExtraStillProvidedToParamlessBlock(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-f4-extra-paramless-control');
		FileSystem::write($dir . '/target.latte', "{block greet}\n{varType string \$extra}\n{\$extra}\n{/block}\n");
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n\n{include greet, extra: 'x'}\n");

		try {
			$ids = $this->isolatedIdsFor($dir, 'user.latte');

			self::assertNotContains('orisai.nette.latte.includeMissingVariable', $ids);
			self::assertNotContains('orisai.nette.latte.includeTypeMismatch', $ids);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/** A named argument matching the own param's name still satisfies it. */
	public function testMatchedNamedArgStillSatisfiesOwnParamAfterExtraFix(): void
	{
		$dir = $this->isolatedDir('latte-block-contract-f4-matched-control');
		FileSystem::write($dir . '/target.latte', "{define greet, string \$label}\n{\$label}\n{/define}\n");
		FileSystem::write($dir . '/user.latte', "{import 'target.latte'}\n\n{include greet, label: 'hi'}\n");

		try {
			self::assertNotContains(
				'orisai.nette.latte.includeMissingVariable',
				$this->isolatedIdsFor($dir, 'user.latte'),
			);
		} finally {
			FileSystem::delete($dir);
		}
	}

	/**
	 * @return list<string>
	 */
	private function idsFor(string $basename): array
	{
		return array_map(
			static fn (Diagnostic $d): string => $d->getIdentifier(),
			$this->checker()->check($this->rel($basename), $this->contextsFor($basename)),
		);
	}

	private function isolatedDir(string $prefix): string
	{
		return TempDirectory::path($prefix . '-test');
	}

	/**
	 * @return list<string>
	 */
	private function isolatedIdsFor(string $dir, string $basename): array
	{
		return array_map(
			static fn (Diagnostic $d): string => $d->getIdentifier(),
			$this->isolatedDiagnosticsFor($dir, $basename),
		);
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function isolatedDiagnosticsFor(string $dir, string $basename): array
	{
		$universe = new LatteUniverse([$dir], $dir);
		$index = new TemplateEdgeIndex($universe, TestAdapter::accessor());
		$capturedOverlay = new CapturedOverlay(new SiteScopeStore($dir . '/__absent_sitescope_store__'), true);
		$resolver = new ContextResolver($index, $universe, $capturedOverlay);
		$checker = new IncludeContractChecker(
			$index,
			$universe,
			$resolver,
			self::getContainer()->getByType(TypeStringResolver::class),
			$capturedOverlay,
		);

		return $checker->check($basename, $resolver->contextsFor($basename));
	}

	/**
	 * @return list<TemplateContext>
	 */
	private function contextsFor(string $basename): array
	{
		return $this->resolver()->contextsFor($this->rel($basename));
	}

	private function checker(): IncludeContractChecker
	{
		if ($this->checker === null) {
			$this->checker = new IncludeContractChecker(
				$this->index(),
				$this->universe(),
				$this->resolver(),
				self::getContainer()->getByType(TypeStringResolver::class),
				$this->capturedOverlay(),
			);
		}

		return $this->checker;
	}

	private function resolver(): ContextResolver
	{
		if ($this->contextResolver === null) {
			$this->contextResolver = new ContextResolver(
				$this->index(),
				$this->universe(),
				$this->capturedOverlay(),
			);
		}

		return $this->contextResolver;
	}

	private function capturedOverlay(): CapturedOverlay
	{
		if ($this->capturedOverlay === null) {
			$this->capturedOverlay = new CapturedOverlay(
				new SiteScopeStore($this->treeDir() . '/__absent_sitescope_store__'),
				true,
			);
		}

		return $this->capturedOverlay;
	}

	private function index(): TemplateEdgeIndex
	{
		if ($this->index === null) {
			$this->index = new TemplateEdgeIndex($this->universe(), TestAdapter::accessor());
		}

		return $this->index;
	}

	private function universe(): LatteUniverse
	{
		if ($this->universe === null) {
			$this->universe = new LatteUniverse([$this->treeDir()], dirname(__DIR__, 3));
		}

		return $this->universe;
	}

	private function treeDir(): string
	{
		return __DIR__ . '/Fixtures/tree';
	}

	private function rel(string $basename): string
	{
		return ProjectRelativePath::relativize(dirname(__DIR__, 3), $this->treeDir() . '/' . $basename);
	}

}
