<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Generator;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_map;
use function is_file;
use function unlink;

final class SimplifiedAstNameScopeSpawnTest extends BaseTestCase
{

	private const AnonymousReturnError = '11 return.type Method class@anonymous/A.php:9::v() should return int but returns string.';

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('simplified-ast-name-scope');
		$this->project->write('src/A.php', <<<'PHP'
<?php declare(strict_types = 1);
namespace SimplifiedAst;
class A
{
	/** @return int */
	public function foo() { return 1; }
	public function make(): object
	{
		return new class {
			/** @return int */
			public function v() { return 'not an int'; }
		};
	}
}

PHP);
		$this->project->write('src/B.php', <<<'PHP'
<?php declare(strict_types = 1);
namespace SimplifiedAst;
function b(A $a): int { return $a->foo(); }

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @dataProvider provideLatte
	 */
	public function testMapBuiltWhileTheFileWasOnlyScannedIsNotServedOnceItIsAnalysed(bool $latte): void
	{
		self::assertSame([], $this->analyse($latte, ['src/B.php']));
		$this->deleteResultCache();

		self::assertSame([self::AnonymousReturnError], $this->analyse($latte, ['src/A.php', 'src/B.php']));
	}

	/**
	 * @dataProvider provideLatte
	 */
	public function testMapBuiltWhileTheFileWasAnalysedIsNotServedOnceItIsOnlyScanned(bool $latte): void
	{
		self::assertSame([self::AnonymousReturnError], $this->analyse($latte, ['src/A.php', 'src/B.php']));
		$this->deleteResultCache();
		self::assertSame([], $this->analyse($latte, ['src/B.php']));
		$this->deleteResultCache();

		self::assertSame([self::AnonymousReturnError], $this->analyse($latte, ['src/A.php', 'src/B.php']));
	}

	public function provideLatte(): Generator
	{
		yield 'latte off' => [false];
		yield 'latte on' => [true];
	}

	/**
	 * @param list<string> $paths
	 * @return list<string>
	 */
	private function analyse(bool $latte, array $paths): array
	{
		$parameters = ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + ['scanDirectories' => [$this->project->path(
			'src',
		)]];
		if ($latte) {
			$parameters += [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			];
		}

		$result = $this->project->analyse($parameters, $paths);
		self::assertSame([], $result['errors'], $result['stderr']);

		return array_map(
			static fn (array $message): string => $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message'],
			$result['messages'],
		);
	}

	private function deleteResultCache(): void
	{
		$resultCache = $this->project->path('tmp/resultCache.php');
		if (is_file($resultCache)) {
			unlink($resultCache);
		}
	}

}
