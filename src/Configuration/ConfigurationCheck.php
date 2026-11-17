<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Configuration;

/**
 * @phpstan-import-type NetteConfig from Configuration
 */
interface ConfigurationCheck
{

	/**
	 * @param NetteConfig $config
	 * @throws InvalidConfiguration
	 */
	public function check(array $config): void;

}
