<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Customs;

use Latte\Engine;
use Nette\Bridges\ApplicationLatte\ILatteFactory;
use Nette\DI\Container;
use OriPhpstan\Nette\Support\ContainerLoader;
use Throwable;
use function is_array;
use function is_file;

final class EngineSource
{

	private ?string $containerLoaderFile;

	private ?string $latteEngineLoaderFile;

	private ContainerLoader $containerLoader;

	public function __construct(
		?string $containerLoader,
		?string $latteEngineLoaderFile,
		?ContainerLoader $loader = null
	)
	{
		$this->containerLoaderFile = $containerLoader;
		$this->latteEngineLoaderFile = $latteEngineLoaderFile;
		$this->containerLoader = $loader ?? new ContainerLoader();
	}

	public function resolve(): ?Engine
	{
		$engine = $this->resolveFromContainerLoader();

		if ($engine !== null) {
			return $engine;
		}

		return $this->resolveFromEngineLoaderFile();
	}

	/**
	 * Whether either loader option is set, whether or not `resolve()` succeeds.
	 */
	public function isConfigured(): bool
	{
		return $this->containerLoaderFile !== null || $this->latteEngineLoaderFile !== null;
	}

	private function resolveFromContainerLoader(): ?Engine
	{
		$containerLoaderFile = $this->containerLoaderFile;

		if ($containerLoaderFile === null || !is_file($containerLoaderFile)) {
			return null;
		}

		try {
			$containers = $this->containerLoader->load($containerLoaderFile);
		} catch (Throwable $e) {
			return null;
		}

		if ($containers instanceof Container) {
			$containers = [$containers];
		}

		if (!is_array($containers)) {
			return null;
		}

		foreach ($containers as $container) {
			if (!$container instanceof Container) {
				continue;
			}

			$engine = $this->resolveFromContainer($container);

			if ($engine !== null) {
				return $engine;
			}
		}

		return null;
	}

	private function resolveFromContainer(Container $container): ?Engine
	{
		try {
			$factory = $container->getByType(ILatteFactory::class, false);
		} catch (Throwable $e) {
			return null;
		}

		if ($factory === null) {
			return null;
		}

		try {
			return $factory->create();
		} catch (Throwable $e) {
			return null;
		}
	}

	private function resolveFromEngineLoaderFile(): ?Engine
	{
		if ($this->latteEngineLoaderFile === null || !is_file($this->latteEngineLoaderFile)) {
			return null;
		}

		try {
			$engine = $this->containerLoader->run($this->latteEngineLoaderFile);
		} catch (Throwable $e) {
			return null;
		}

		return $engine instanceof Engine ? $engine : null;
	}

}
