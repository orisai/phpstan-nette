<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Latte3;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;

/**
 * Scripts with data, elements read as text, scripts and styles in <svg>, URLs of inserted content, filtered captures
 * and unescaped content add no finding of the generated code at level max with the strict cast rule; a cast the template writes is judged.
 *
 * @group latte3
 */
final class ScriptContentSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('script-content');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testOnlyThePrintedArraysAreReported(): void
	{
		$this->project->write(
			'src/script.latte',
			FileSystem::read(__DIR__ . '/Fixtures/script-content.latte'),
		);
		$this->project->write('src/part.latte', "part\n");

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'level' => 'max',
				'strictRules' => ['allRules' => false, 'uselessCast' => true],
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
			'script.latte:3' . $echo,
			'script.latte:6' . $echo,
			'script.latte:8' . $echo,
			'script.latte:11' . $echo,
			'script.latte:17 cast.useless Casting to string something that\'s already string.',
			'script.latte:18 cast.useless Casting to string something that\'s already string.',
			'script.latte:19' . $echo,
		], $findings);
	}

}
