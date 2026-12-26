<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use Nette\IOException;
use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Cache\LatteAnalysisCache;
use OriPhpstan\Nette\Latte\Forms\FormRegion;
use OriPhpstan\Nette\Latte\Forms\FormSite;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapterAccessor;
use OriPhpstan\Trace\Support\OpenQuestions;
use function array_map;
use function sha1;

/**
 * Per-template form macro sites (every {form}/{formContext}/<form n:name> scope with the control references inside
 * it) and what stands outside every one, read from the installed Latte's adapter facts and kept content-addressed.
 *
 * @phpstan-import-type FormSiteData from FormSite
 * @phpstan-import-type FormRegionData from FormRegion
 */
final class FormMacroCollector
{

	private const CACHE_NODE_ID = 'latteforms-macros-v5';

	private LatteUniverse $universe;

	private LatteVersionAdapterAccessor $adapterAccessor;

	private ?LatteAnalysisCache $cache;

	private ?OpenQuestions $questions;

	/** @var array<string, array{list<FormSite>, list<FormRegion>}> */
	private array $factsByPath = [];

	/** @var array<string, string>|null */
	private ?array $filesByPath = null;

	public function __construct(
		LatteUniverse $universe,
		LatteVersionAdapterAccessor $adapterAccessor,
		?LatteAnalysisCache $cache = null,
		?OpenQuestions $questions = null
	)
	{
		$this->questions = $questions;
		$this->universe = $universe;
		$this->adapterAccessor = $adapterAccessor;
		$this->cache = $cache;
	}

	/**
	 * @return list<FormSite>
	 */
	public function sitesFor(string $templateRelPath): array
	{
		return $this->factsFor($templateRelPath)[0];
	}

	/**
	 * @return list<FormRegion>
	 */
	public function regionsFor(string $templateRelPath): array
	{
		return $this->factsFor($templateRelPath)[1];
	}

	/**
	 * @return string|null the absolute path, null for no analysed template and none outside the analysed paths that may be read
	 */
	public function fileOf(string $templateRelPath): ?string
	{
		if ($this->filesByPath === null) {
			$map = [];
			foreach ($this->universe->files() as $file) {
				$map[$this->universe->relativePath($file)] = $file;
			}

			$this->filesByPath = $map;
		}

		return $this->filesByPath[$templateRelPath] ?? $this->universe->outsideFile($templateRelPath);
	}

	/**
	 * @return array{list<FormSite>, list<FormRegion>}
	 */
	private function factsFor(string $templateRelPath): array
	{
		return $this->factsByPath[$templateRelPath] ??= $this->load($templateRelPath);
	}

	/**
	 * @return array{list<FormSite>, list<FormRegion>}
	 */
	private function load(string $templateRelPath): array
	{
		$file = $this->fileOf($templateRelPath);
		if ($file === null) {
			return [[], []];
		}

		try {
			$source = FileSystem::read($file);
		} catch (IOException $e) { // @codeCoverageIgnoreStart a listed template that cannot be read
			return [[], []];
		} // @codeCoverageIgnoreEnd

		if ($this->cache === null) {
			return $this->scan($source, $templateRelPath);
		}

		/** @var array{sites: list<FormSiteData>, regions: list<FormRegionData>} $entry */
		$entry = $this->cache->rememberContentAddressed(
			sha1($source),
			self::CACHE_NODE_ID . '|' . $this->adapterAccessor->get()->family()->id() . '|' . LatteFormsCodeVersion::get()
				. '|' . $this->adapterAccessor->get()->factsSalt(),
			function () use ($source, $templateRelPath): array {
				[$sites, $regions] = $this->scan($source, $templateRelPath);

				$siteData = array_map(static fn (FormSite $site): array => $site->toArray(), $sites);
				$regionData = array_map(static fn (FormRegion $region): array => $region->toArray(), $regions);

				return ['sites' => $siteData, 'regions' => $regionData];
			},
		);

		$sites = array_map(static fn (array $site): FormSite => FormSite::fromArray($site), $entry['sites']);
		$regions = array_map(
			static fn (array $region): FormRegion => FormRegion::fromArray($region),
			$entry['regions'],
		);

		return [$sites, $regions];
	}

	/**
	 * @return array{list<FormSite>, list<FormRegion>}
	 */
	private function scan(string $latteSource, string $templateRelPath): array
	{
		if ($this->questions !== null) {
			$this->questions->computing('macro sites');
		}

		$facts = $this->adapterAccessor->get()->extractFacts($latteSource, $templateRelPath);

		return [$facts->getFormSites(), $facts->getFormRegions()];
	}

}
