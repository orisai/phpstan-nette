<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Compile\ProjectRelativePath;
use OriPhpstan\Nette\Latte\Includes\EdgeFingerprint;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function array_map;
use function dirname;

final class EdgeFingerprintTest extends BaseTestCase
{

	/** A fixed slice hash for the tests that do not exercise the slice-hash window. */
	private const NoSlice = '';

	public function testEmptySitesIsStable(): void
	{
		self::assertSame(
			EdgeFingerprint::compute([], [], [], self::NoSlice),
			EdgeFingerprint::compute([], [], [], self::NoSlice),
		);
	}

	public function testSameSitesProduceSameFingerprintRegardlessOfInputOrder(): void
	{
		$a = $this->site('include', 'partial.latte', 'w => $n', 1);
		$b = $this->site('include', 'other.latte', '', 2);

		self::assertSame(
			EdgeFingerprint::compute([$a, $b], [], [], self::NoSlice),
			EdgeFingerprint::compute([$b, $a], [], [], self::NoSlice),
			'input order must not affect the fingerprint - only the sorted (line, tag, ...) sequence does',
		);
	}

	public function testSitesOfOneLineAndTargetSortByTagKindAndBlockWhateverTheirOrder(): void
	{
		$pairs = [
			[$this->site('include', 'x', '', 1), $this->site('import', 'x', '', 1)],
			[
				$this->site('include', 'x', '', 1),
				new IncludeTarget('include', IncludeTarget::KIND_STATIC_BLOCK, 'x', null, '', 1),
			],
			[
				new IncludeTarget('include', IncludeTarget::KIND_STATIC_FILE, 'x.latte', 'x.latte', '', 1, 'a'),
				new IncludeTarget('include', IncludeTarget::KIND_STATIC_FILE, 'x.latte', 'x.latte', '', 1, 'b'),
			],
		];

		foreach ($pairs as [$a, $b]) {
			self::assertSame(
				EdgeFingerprint::compute([$a, $b], [], [], self::NoSlice),
				EdgeFingerprint::compute([$b, $a], [], [], self::NoSlice),
			);
		}
	}

	public function testArgsSourceEditChangesFingerprint(): void
	{
		$before = EdgeFingerprint::compute(
			[$this->site('include', 'partial.latte', 'w => $n', 1)],
			[],
			[],
			self::NoSlice,
		);
		$after = EdgeFingerprint::compute([$this->site('include', 'partial.latte', '', 1)], [], [], self::NoSlice);

		self::assertNotSame($before, $after, 'dropping an include argument must change the fingerprint');
	}

	public function testRawTargetEditChangesFingerprint(): void
	{
		$before = EdgeFingerprint::compute(
			[$this->site('include', 'partial.latte', 'w => $n', 1)],
			[],
			[],
			self::NoSlice,
		);
		$after = EdgeFingerprint::compute(
			[$this->site('include', 'other-partial.latte', 'w => $n', 1)],
			[],
			[],
			self::NoSlice,
		);

		self::assertNotSame($before, $after);
	}

	public function testTagEditChangesFingerprint(): void
	{
		$before = EdgeFingerprint::compute([$this->site('include', 'partial.latte', '', 1)], [], [], self::NoSlice);
		$after = EdgeFingerprint::compute([$this->site('embed', 'partial.latte', '', 1)], [], [], self::NoSlice);

		self::assertNotSame($before, $after);
	}

	public function testResolvedPathNullVersusEmptyDoesNotCollide(): void
	{
		$dynamic = new IncludeTarget('include', IncludeTarget::KIND_DYNAMIC, '$tpl', null, '', 1);
		$staticEmpty = new IncludeTarget('include', IncludeTarget::KIND_DYNAMIC, '$tpl', '', '', 1);

		self::assertNotSame(
			EdgeFingerprint::compute([$dynamic], [], [], self::NoSlice),
			EdgeFingerprint::compute([$staticEmpty], [], [], self::NoSlice),
		);
	}

	/**
	 * A {layout}/{extends} edge reads the includer's top-level vars, so an edit of one changes the includer's
	 * fingerprint.
	 */
	public function testTopLevelVarEditChangesFingerprint(): void
	{
		$sites = [$this->site('layout', '@layout.latte', '', 1)];

		$before = EdgeFingerprint::compute($sites, ['childVar' => 'int'], [], self::NoSlice);
		$after = EdgeFingerprint::compute($sites, ['childVar' => 'string'], [], self::NoSlice);

		self::assertNotSame($before, $after, 'a top-level {var} type edit must change the fingerprint');
	}

	/**
	 * An includer's missing-variable check reads the target's top-level defaults, so adding or removing one changes the
	 * target's fingerprint.
	 */
	public function testTopLevelDefaultEditChangesFingerprint(): void
	{
		$sites = [$this->site('include', 'partial.latte', '', 1)];

		$before = EdgeFingerprint::compute($sites, [], [], self::NoSlice);
		$after = EdgeFingerprint::compute($sites, [], ['must'], self::NoSlice);

		self::assertNotSame($before, $after, 'gaining a top-level {default} must change the fingerprint');
	}

	/**
	 * The property shapes of every {templateType} class reachable through the file's include graph fold into its
	 * fingerprint.
	 */
	public function testTemplateTypeVarEditChangesFingerprint(): void
	{
		$sites = [$this->site('include', 'partial.latte', '', 1)];

		$before = EdgeFingerprint::compute($sites, [], [], self::NoSlice, ['n' => 'int']);
		$after = EdgeFingerprint::compute($sites, [], [], self::NoSlice, ['n' => 'string']);

		self::assertNotSame($before, $after, 'a {templateType} class property retype must change the fingerprint');
	}

	public function testOmittingTemplateTypeVarsProducesTheSameFingerprintAsAnExplicitEmptyArray(): void
	{
		$sites = [$this->site('include', 'partial.latte', '', 1)];

		self::assertSame(
			EdgeFingerprint::compute($sites, [], [], self::NoSlice),
			EdgeFingerprint::compute($sites, [], [], self::NoSlice, []),
		);
	}

	public function testTemplateTypeVarsOrderDoesNotAffectFingerprint(): void
	{
		$sites = [$this->site('include', 'partial.latte', '', 1)];

		self::assertSame(
			EdgeFingerprint::compute($sites, [], [], self::NoSlice, ['a' => 'int', 'b' => 'string']),
			EdgeFingerprint::compute($sites, [], [], self::NoSlice, ['b' => 'string', 'a' => 'int']),
		);
	}

	public function testTopLevelVarsOrderDoesNotAffectFingerprint(): void
	{
		$sites = [$this->site('layout', '@layout.latte', '', 1)];

		self::assertSame(
			EdgeFingerprint::compute($sites, ['a' => 'int', 'b' => 'string'], [], self::NoSlice),
			EdgeFingerprint::compute($sites, ['b' => 'string', 'a' => 'int'], [], self::NoSlice),
		);
	}

	/** The file's own SiteScopeStore slice folds into its fingerprint, so a capture-only change is seen. */
	public function testSiteScopeSliceHashEditChangesFingerprint(): void
	{
		$sites = [$this->site('include', 'partial.latte', '', 1)];

		$before = EdgeFingerprint::compute($sites, [], [], 'slice-hash-a');
		$after = EdgeFingerprint::compute($sites, [], [], 'slice-hash-b');

		self::assertNotSame($before, $after, 'a changed store slice hash must change the fingerprint');
	}

	public function testIdenticalSiteScopeSliceHashProducesIdenticalFingerprint(): void
	{
		$sites = [$this->site('include', 'partial.latte', '', 1)];

		self::assertSame(
			EdgeFingerprint::compute($sites, [], [], 'same-slice-hash'),
			EdgeFingerprint::compute($sites, [], [], 'same-slice-hash'),
		);
	}

	/**
	 * An unrelated neighbour's edit leaves the outgoing sites and fingerprint of a file never referencing it
	 * byte-identical, through an index rebuilt from disk.
	 *
	 * @group latte2
	 */
	public function testUnrelatedNeighborSiteDoesNotAffectFingerprintOfDisjointSet(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$dir = TempDirectory::inProject('latte-edgefp-test');
		FileSystem::createDir($dir);

		try {
			FileSystem::write(
				$dir . '/fileA.latte',
				"{varType int \$n}\n{default \$n = 1}\n{include 'fileB.latte', w => 1}\n",
			);
			FileSystem::write($dir . '/fileB.latte', "{\$w}\n");
			FileSystem::write($dir . '/fileC.latte', "unrelated\n");

			$before = $this->outgoingFingerprintFor($dir, $projectRoot, 'fileA.latte');

			// fileC.latte is never referenced by fileA.latte's own sites.
			FileSystem::write($dir . '/fileC.latte', "unrelated - edited\n");

			$after = $this->outgoingFingerprintFor($dir, $projectRoot, 'fileA.latte');

			self::assertSame($before, $after);
		} finally {
			FileSystem::delete($dir);
		}
	}

	private function site(string $tag, string $rawTarget, string $argsSource, int $line): IncludeTarget
	{
		return new IncludeTarget($tag, IncludeTarget::KIND_STATIC_FILE, $rawTarget, $rawTarget, $argsSource, $line);
	}

	/**
	 * @return array{sites: list<array{tag: string, kind: string, rawTarget: string, resolvedPath: string|null, argsSource: string, latteLine: int, block: string|null, patterns: list<string>, possible: bool}>, fingerprint: string}
	 */
	private function outgoingFingerprintFor(string $dir, string $projectRoot, string $basename): array
	{
		// A FRESH LatteUniverse/TemplateEdgeIndex per call - not a shared/cached instance - so this
		// proves the contract from disk, not merely from a memoized in-process value.
		$universe = new LatteUniverse([$dir], $projectRoot);
		$index = new TemplateEdgeIndex($universe, TestAdapter::accessor());
		$rel = ProjectRelativePath::relativize($projectRoot, $dir . '/' . $basename);
		$absolute = $dir . '/' . $basename;
		$sites = $index->outgoingSites($rel);
		$facts = $index->factsFor($absolute);

		return [
			'sites' => array_map(static fn (IncludeTarget $site): array => $site->toArray(), $sites),
			'fingerprint' => EdgeFingerprint::compute(
				$sites,
				$facts->getTopLevelVars(),
				$facts->getTopLevelDefaults(),
				self::NoSlice,
			),
		];
	}

}
