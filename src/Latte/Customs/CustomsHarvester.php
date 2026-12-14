<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Customs;

use Latte\Engine;
use OriPhpstan\Nette\Latte\Compile\VendorErrorContainment;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Version\LatteVersionAdapterFactory;
use Throwable;

final class CustomsHarvester
{

	private EngineSource $engineSource;

	private LatteVersionAdapterFactory $adapterFactory;

	private ExtensionSourceSalt $extensionSourceSalt;

	private ?LatteUniverse $universe;

	private ?HarvestedCustoms $harvested = null;

	public function __construct(
		EngineSource $engineSource,
		LatteVersionAdapterFactory $adapterFactory,
		ExtensionSourceSalt $extensionSourceSalt,
		?LatteUniverse $universe = null
	)
	{
		$this->engineSource = $engineSource;
		$this->adapterFactory = $adapterFactory;
		$this->extensionSourceSalt = $extensionSourceSalt;
		$this->universe = $universe;
	}

	public function harvest(): HarvestedCustoms
	{
		if ($this->harvested === null) {
			$this->harvested = $this->doHarvest();
		}

		return $this->harvested;
	}

	public function hasConfiguredSource(): bool
	{
		return $this->engineSource->isConfigured();
	}

	private function doHarvest(): HarvestedCustoms
	{
		$engine = $this->contained(fn (): ?Engine => $this->engineSource->resolve());

		if ($engine === null) {
			return HarvestedCustoms::empty();
		}

		// Outside the containment: a missing reader is a defect of this library, never an empty harvest.
		$reader = $this->adapterFactory->createEngineReader();

		$sourceSalt = $this->extensionSourceSalt;

		$harvested = $this->contained(
			static fn (): HarvestedCustoms => $reader->read($engine)->withExtensionSources($sourceSalt),
		) ?? HarvestedCustoms::empty();

		return $this->withLoaderFilters($harvested);
	}

	/**
	 * Adds the loaders' answers for every filter name the analysed templates may use to the salt.
	 */
	private function withLoaderFilters(HarvestedCustoms $harvested): HarvestedCustoms
	{
		$universe = $this->universe;
		if ($harvested->getFilterLoaders() === null || $universe === null) {
			return $harvested;
		}

		// A failed scan drops the loaders: without the salt lines their answers could change unseen by both caches.
		return $this->contained(
			static fn (): HarvestedCustoms => $harvested->withLoaderFilters(
				FilterNameScan::scan($universe->files()),
			),
		) ?? $harvested->withoutFilterLoaders('the analysed templates could not be scanned for filter names');
	}

	/**
	 * Runs the body with every error severity contained and dropped; a throwing body gives null.
	 *
	 * @template T
	 * @param callable(): (T|null) $body
	 * @return T|null
	 */
	private function contained(callable $body)
	{
		try {
			return VendorErrorContainment::run(
				$body,
				static function (int $severity, string $message): void {
				},
			);
		} catch (Throwable $e) {
			return null;
		}
	}

}
