<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Toolkit;

use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function dirname;
use function explode;
use function function_exists;
use function realpath;
use function strpos;
use function sys_get_temp_dir;
use function trim;
use const PHP_BINARY;

final class TempDirectoryTest extends BaseTestCase
{

	private const PROCESS = <<<'PHP'
[, $autoload, $fork] = $argv;
require $autoload;
$path = \Tests\OriPhpstan\Nette\Toolkit\TempDirectory::path('temp-directory-test');
$project = \Tests\OriPhpstan\Nette\Toolkit\TempDirectory::inProject('temp-directory-test', '.txt');
mkdir($path);
file_put_contents($project, 'x');
if ($fork === '1') {
	$child = pcntl_fork();
	if ($child === 0) {
		exit(0);
	}
	pcntl_waitpid($child, $status);
	clearstatcache();
	echo is_dir($path) && is_file($project) ? 'kept' : 'removed', "\n";
}
echo $path, "\n", $project, "\n";
PHP;

	public function testPathsAreNewAndUnique(): void
	{
		$first = TempDirectory::path('temp-directory-test');
		$second = TempDirectory::path('temp-directory-test', '.latte');

		self::assertNotSame($first, $second);
		self::assertSame(sys_get_temp_dir() . '/' . TempDirectory::DIRECTORY, dirname($first));
		self::assertFileDoesNotExist($first);
		self::assertFileDoesNotExist($second);
		self::assertStringEndsWith('.latte', $second);
	}

	public function testProjectPathsLieUnderTheProjectRoot(): void
	{
		$path = TempDirectory::inProject('temp-directory-test');

		self::assertSame(0, strpos((string) realpath(dirname($path)), (string) realpath(dirname(__DIR__, 3)) . '/'));
	}

	public function testThePathsAreRemovedWhenTheProcessEnds(): void
	{
		[$path, $project] = $this->spawn('0');

		self::assertFileDoesNotExist($path);
		self::assertFileDoesNotExist($project);
	}

	public function testAForkedChildLeavesThePathsOfItsParent(): void
	{
		if (!function_exists('pcntl_fork')) {
			self::markTestSkipped('Forking needs the pcntl extension.');
		}

		[$kept, $path, $project] = $this->spawn('1');

		self::assertSame('kept', $kept);
		self::assertFileDoesNotExist($path);
		self::assertFileDoesNotExist($project);
	}

	/**
	 * @return list<string>
	 */
	private function spawn(string $fork): array
	{
		$process = new Process([PHP_BINARY, '-r', self::PROCESS, '--', dirname(__DIR__, 2) . '/autoload.php', $fork]);
		$process->mustRun();

		return explode("\n", trim($process->getOutput()));
	}

}
