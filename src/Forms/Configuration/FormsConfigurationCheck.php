<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Configuration;

use OriPhpstan\Nette\Configuration\ConfigurationCheck;
use OriPhpstan\Nette\Configuration\InvalidConfiguration;
use OriPhpstan\Nette\Forms\Catalog\Stub\FormModifierCatalog;
use OriPhpstan\Nette\Forms\Catalog\Stub\FormReplicatorCatalog;
use OriPhpstan\Nette\Forms\Catalog\Stub\FormRuleTypeCatalog;
use OriPhpstan\Nette\Forms\Catalog\Stub\FormValueTypeCatalog;
use OriPhpstan\Nette\Tracing\Support\BootstrapFilesLoader;
use PHPStan\Reflection\ReflectionProvider;
use function sprintf;
use function strtolower;

final class FormsConfigurationCheck implements ConfigurationCheck
{

	private const BUILT_IN_CATALOGS = [
		FormValueTypeCatalog::class,
		FormModifierCatalog::class,
		FormRuleTypeCatalog::class,
		FormReplicatorCatalog::class,
	];

	private ReflectionProvider $reflectionProvider;

	private ?BootstrapFilesLoader $bootstrapFilesLoader;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		?BootstrapFilesLoader $bootstrapFilesLoader = null
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->bootstrapFilesLoader = $bootstrapFilesLoader;
	}

	public function check(array $config): void
	{
		$catalogs = $config['forms']['catalogs'];
		if ($catalogs === []) {
			return;
		}

		// The coordinator validates before PHPStan runs %bootstrapFiles%, and a catalog class may be
		// loadable only through an autoloader they register.
		if ($this->bootstrapFilesLoader !== null) {
			$this->bootstrapFilesLoader->load();
		}

		foreach ($catalogs as $catalog) {
			if (!$this->reflectionProvider->hasClass($catalog)) {
				throw new InvalidConfiguration(
					sprintf('orisai.nette.forms.catalogs: class "%s" does not exist.', $catalog),
				);
			}
		}

		// Inherited methods count too, so a user catalog extending a built-in one is rejected as a duplicate.
		$declaredBy = [];
		foreach ([...self::BUILT_IN_CATALOGS, ...$catalogs] as $catalogName) {
			if (!$this->reflectionProvider->hasClass($catalogName)) {
				continue;
			}

			$catalog = $this->reflectionProvider->getClass($catalogName);
			foreach ($catalog->getNativeReflection()->getMethods() as $method) {
				$name = strtolower($method->getName());
				if (isset($declaredBy[$name]) && $declaredBy[$name] !== $catalog->getName()) {
					throw new InvalidConfiguration(sprintf(
						'orisai.nette.forms.catalogs: method "%s" is declared by both %s and %s.',
						$method->getName(),
						$declaredBy[$name],
						$catalog->getName(),
					));
				}

				$declaredBy[$name] = $catalog->getName();
			}
		}
	}

}
