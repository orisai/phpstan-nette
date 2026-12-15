<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Includes;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Discovery\CandidatePath;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;

/** The auto-layout edges the discovery records imply between the templates of one renderer. */
final class DiscoveryLayoutEdgesTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const RENDERER = 'Fixture\\ProbePresenter';

	private const OTHER_RENDERER = 'Fixture\\OtherProbePresenter';

	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = TempDirectory::path('latte-discovery-layout-edges');
		FileSystem::write($this->dir . '/templates/page.latte', "{block content}x{/block}\n");
		FileSystem::write($this->dir . '/templates/@layout.latte', "{block content}fallback{/block}\n");
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);
		parent::tearDown();
	}

	public function testTwoRenderersSharingTheLayoutOfATemplateGiveOneEdge(): void
	{
		$index = $this->index([
			'page.latte' => [
				$this->record(CandidatePath::KIND_FORMULA, 'detail', self::RENDERER),
				$this->record(CandidatePath::KIND_FORMULA, 'detail', self::OTHER_RENDERER),
			],
			'@layout.latte' => [
				$this->record(CandidatePath::KIND_LAYOUT, null, self::RENDERER),
				$this->record(CandidatePath::KIND_LAYOUT, null, self::OTHER_RENDERER),
			],
		]);

		$fileEdges = [];
		foreach ($index->incomingEdges('@layout.latte') as $edge) {
			if ($edge['site']->getKind() === IncludeTarget::KIND_STATIC_FILE) {
				$fileEdges[] = $edge['includer'];
			}
		}

		self::assertSame(['page.latte'], $fileEdges);
	}

	public function testARecordedTemplateOutsideTheAnalysedPathsGetsNoLayout(): void
	{
		$index = $this->index([
			'gone.latte' => [$this->record(CandidatePath::KIND_FORMULA, 'detail', self::RENDERER)],
			'@layout.latte' => [$this->record(CandidatePath::KIND_LAYOUT, null, self::RENDERER)],
		]);

		self::assertSame([], $index->autoLayoutAncestors('gone.latte'));
	}

	/**
	 * @param array<string, list<array{class: string, view: string|null, kind: string, certainty: string}>> $records
	 */
	private function index(array $records): TemplateEdgeIndex
	{
		$store = new DiscoveryStore($this->dir . '/store');
		$store->replaceWith($records, [self::RENDERER, self::OTHER_RENDERER], []);
		$universe = new LatteUniverse([$this->dir . '/templates'], $this->dir . '/templates');

		return new TemplateEdgeIndex($universe, TestAdapter::accessor(), null, $store, true);
	}

	/**
	 * @return array{class: string, view: string|null, kind: string, certainty: string}
	 */
	private function record(string $kind, ?string $view, string $class): array
	{
		return ['class' => $class, 'view' => $view, 'kind' => $kind, 'certainty' => Certainty::UNKNOWN];
	}

}
