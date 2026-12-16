<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Configuration;

/**
 * @phpstan-import-type NetteConfig from Configuration
 */
final class ConfigurationGuard
{

	/** @var NetteConfig */
	private array $config;

	/** @var array<ConfigurationCheck> */
	private array $checks;

	private bool $validated = false;

	/**
	 * @param array<ConfigurationCheck> $checks
	 */
	public function __construct(Configuration $configuration, array $checks)
	{
		$this->config = $configuration->toArray();
		$this->checks = $checks;
	}

	public function validate(): void
	{
		if ($this->validated) {
			return;
		}

		foreach ($this->checks as $check) {
			$check->check($this->config);
		}

		$this->validated = true;
	}

	public function isFormsEnabled(): bool
	{
		return $this->config['forms']['enabled'];
	}

	public function isComponentEnabled(): bool
	{
		return $this->config['component']['enabled'];
	}

	public function isLatteEnabled(): bool
	{
		return $this->config['latte']['enabled'];
	}

	public function isLatteNarrowingEnabled(): bool
	{
		return $this->isLatteEnabled() && $this->config['latte']['narrowing']['enabled'];
	}

	public function isLatteDiscoveryEnabled(): bool
	{
		return $this->isLatteEnabled() && $this->config['latte']['discovery']['enabled'];
	}

	public function hasTemplateFactoryContainerLoader(): bool
	{
		return $this->config['latte']['templateFactoryContainerLoader'] !== null;
	}

	public function isDicEnabled(): bool
	{
		return $this->config['dic']['containerLoader'] !== null;
	}

	public function isLinkEnabled(): bool
	{
		return $this->config['link']['enabled'];
	}

	public function isBridgeEnabled(): bool
	{
		return $this->isFormsEnabled() && $this->isLatteEnabled();
	}

}
