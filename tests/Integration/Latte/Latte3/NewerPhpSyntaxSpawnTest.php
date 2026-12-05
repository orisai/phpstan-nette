<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Latte3;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function str_replace;

// Latte 3.1.10 prints PHP 8.5's pipe operator as written. Below PHP 8.5 the compiled template does not parse, which
// PHPStan treats as a severe error, printing nothing else of the run: the template reports it as its own compile
// error instead, and the other templates keep their findings.
/**
 * @group latte31
 */
final class NewerPhpSyntaxSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		if (!InstalledVersionsGuard::satisfies('latte/latte', '>=3.1.10')) {
			self::markTestSkipped('Latte 3.1.10 compiles the pipe operator.');
		}

		$this->project = ScratchProject::create('newer-php-syntax');
	}

	protected function tearDown(): void
	{
		if (isset($this->project)) {
			$this->project->cleanup();
		}

		parent::tearDown();
	}

	public function testPipeBelowPhp85IsTheTemplatesOwnErrorAndHidesNoOther(): void
	{
		$this->project->write('src/pipe.latte', "\n{='abc' |> strtoupper(...)}\n");
		$this->project->write('src/broken.latte', "{if \$x}\n");
		$this->project->write('src/fine.latte', "{\$undefined}\n");

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'phpVersion' => 80400,
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings);

		self::assertSame(
			[
				'broken.latte:2 orisai.nette.latte.parseError Unexpected end, expecting {/if} (on line 2 at column 1)',
				'fine.latte:1 variable.undefined Undefined variable: $undefined',
				'pipe.latte:2 orisai.nette.latte.parseError Template needs PHP 8.5, the analysed PHP version is 8.4.',
			],
			$findings,
		);
		self::assertSame(
			'Latte writes its PHP expressions into the compiled template as they are, which PHP 8.4 does not parse: Syntax'
				. " error, unexpected '>'",
			$this->project->tipOf(
				$this->project->path('src/pipe.latte'),
				2,
				'Template needs PHP 8.5, the analysed PHP version is 8.4.',
			),
		);
	}

}
