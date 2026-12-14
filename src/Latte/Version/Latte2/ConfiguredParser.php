<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Version\Latte2;

use Latte\Parser;
use OriPhpstan\Nette\Latte\Customs\CustomsHarvester;

/** A Latte 2 parser set up as the project engine's: its content type and its parser's default syntax. */
final class ConfiguredParser
{

	private ?CustomsHarvester $harvester;

	public function __construct(?CustomsHarvester $harvester = null)
	{
		$this->harvester = $harvester;
	}

	public function create(): Parser
	{
		$parser = new Parser();
		$settings = $this->settings();
		if (isset($settings['contentType'])) {
			$parser->setContentType($settings['contentType']);
		}

		if (isset($settings['syntax'])) {
			$parser->defaultSyntax = $settings['syntax'];
		}

		return $parser;
	}

	public function contentType(): ?string
	{
		return $this->settings()['contentType'] ?? null;
	}

	/**
	 * @return array<string, string>
	 */
	private function settings(): array
	{
		return $this->harvester !== null ? $this->harvester->harvest()->getEngineSettings() : [];
	}

}
