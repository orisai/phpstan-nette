<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Latte3;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;

// The value printed in <title>, <textarea>, an HTML document attribute (srcdoc) and a URL attribute reaches echo
// with its own type, whichever escaping the installed Latte 3.1 emits there: escapeRcData(), formatSrcdocAttribute(),
// escapeHtmlAttr() and the null-safe URL check since 3.1.8.
/**
 * @group latte31
 */
final class EchoEscapingPositionsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('echo-escaping-positions');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAnArrayIsReportedInEveryPositionAndANullableStringNowhere(): void
	{
		$this->project->write(
			'src/positions.latte',
			FileSystem::read(__DIR__ . '/Fixtures/echo-escaping-positions.latte'),
		);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['identifier']
				. ' ' . $message['message'];
		}

		$echo = ' echo.nonString Parameter #1 (array<int>) of echo cannot be converted to string.';
		self::assertSame([
			'positions.latte:3' . $echo,
			'positions.latte:4' . $echo,
			'positions.latte:5' . $echo,
			'positions.latte:6' . $echo,
			'positions.latte:7' . $echo,
		], $findings);
	}

}
