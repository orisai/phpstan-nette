<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Mapping;

use Nette\Application\IPresenterFactory;
use Nette\Application\PresenterFactory;
use Nette\DI\Container;
use OriPhpstan\Nette\Support\ContainerLoader;
use Throwable;
use function is_array;
use function is_file;

/**
 * The presenter factories of the containers the DI loader builds, one per container.
 */
final class PresenterMappings
{

	private ?string $loaderFile;

	private ContainerLoader $containerLoader;

	private bool $loaded = false;

	/** @var list<PresenterMapping>|null */
	private ?array $mappings = null;

	public function __construct(?string $loaderFile, ?ContainerLoader $containerLoader = null)
	{
		$this->loaderFile = $loaderFile;
		$this->containerLoader = $containerLoader ?? new ContainerLoader();
	}

	/**
	 * @return list<PresenterMapping>|null null where no loader is configured, it fails, or a container has another
	 *                                     presenter factory than Nette's
	 */
	public function get(): ?array
	{
		if (!$this->loaded) {
			$this->loaded = true;
			$this->mappings = $this->load();
		}

		return $this->mappings;
	}

	/**
	 * @return list<PresenterMapping>|null
	 */
	private function load(): ?array
	{
		if ($this->loaderFile === null || !is_file($this->loaderFile)) {
			return null;
		}

		try {
			$containers = $this->containerLoader->load($this->loaderFile);
		} catch (Throwable $e) {
			return null;
		}

		if ($containers instanceof Container) {
			$containers = [$containers];
		}

		if (!is_array($containers) || $containers === []) {
			return null;
		}

		$mappings = [];
		foreach ($containers as $container) {
			if (!$container instanceof Container) {
				return null;
			}

			try {
				$factory = $container->getByType(IPresenterFactory::class, false);
			} catch (Throwable $e) {
				return null;
			}

			if (!$factory instanceof PresenterFactory) {
				return null;
			}

			$mappings[] = new PresenterMapping($factory);
		}

		return $mappings;
	}

}
