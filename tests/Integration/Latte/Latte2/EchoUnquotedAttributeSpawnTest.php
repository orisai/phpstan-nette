<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Latte2;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;

// Latte 2 escapes an unquoted attribute value with escapeHtmlAttrUnquoted(), a URL one around safeUrl(); the value
// reaches echo with its own type there too.
/**
 * @group latte2
 */
final class EchoUnquotedAttributeSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('echo-unquoted-attribute');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAnArrayInAnUnquotedAttributeIsReportedAndANullableStringIsNot(): void
	{
		$this->project->write(
			'src/unquoted.latte',
			FileSystem::read(__DIR__ . '/Fixtures/echo-unquoted-attribute.latte'),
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
			'unquoted.latte:3' . $echo,
			'unquoted.latte:4' . $echo,
		], $findings);
	}

}
