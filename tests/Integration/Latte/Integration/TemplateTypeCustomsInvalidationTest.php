<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Utils\FileSystem;
use Symfony\Component\Process\Process;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_pop;
use function dirname;
use function explode;
use function implode;
use function str_replace;
use function uniqid;
use const PHP_BINARY;

/**
 * A docblock tag added to a method of the {templateType} class re-analyses the consuming template on a warm run, its
 * own bytes unchanged.
 *
 * @group latte2
 */
final class TemplateTypeCustomsInvalidationTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	private const PROBE_PREFIX = 'InvalidationProbe';

	public function testAddingAFilterDocblockTagToAnAlreadyTypedMethodInvalidatesTheUneditedConsumingTemplate(): void
	{
		$projectRoot = dirname(__DIR__, 4);
		$className = self::PROBE_PREFIX . str_replace('.', '', uniqid('', true));
		$fqcn = 'Tests\OriPhpstan\Nette\Unit\Latte\Customs\Fixtures\\' . $className;
		$scratch = TempDirectory::inProject('latte-template-type-invalidation-test');
		$srcDir = $scratch . '/src';
		$classFile = $scratch . '/probe/' . $className . '.php';
		FileSystem::createDir($srcDir);

		try {
			FileSystem::write($classFile, $this->classSource($fqcn, false));
			FileSystem::write(
				$srcDir . '/main.latte',
				"{templateType $fqcn}\n{varType int \$n}\n{\$n|probeMethod}\n",
			);

			$tmpDir = $scratch . '/pstmp';

			// $classFile is listed alongside $srcDir (not just reachable via class_exists()'s real
			// autoload): production's own templateType classes live inside app/, itself part of the
			// real config's analysed paths, so this mirrors that shape - a templateType class OUTSIDE
			// paths! is never in PHPStan's own tracked-file/dependency-hash universe at all, regardless
			// of any edge referencing its class name, and undercounts what the edge fix can prove.
			$run1 = $this->spawn($projectRoot, $srcDir, $classFile, $tmpDir);
			self::assertStringContainsString(
				"Unknown Latte filter 'probeMethod'.",
				$run1,
				'run 1 (no @filter tag yet) must report unknownFilter: ' . $run1,
			);

			$run2 = $this->spawn($projectRoot, $srcDir, $classFile, $tmpDir);
			self::assertSame($run1, $run2, 'warm no-op spawn must be a cache hit (byte-identical output)');

			// The templateType class's OWN file changes (a docblock tag added to an ALREADY public,
			// already-typed method - no native signature delta); the consuming main.latte is never
			// touched.
			FileSystem::write($classFile, $this->classSource($fqcn, true));

			$run3 = $this->spawn($projectRoot, $srcDir, $classFile, $tmpDir);
			self::assertStringNotContainsString(
				'Unknown Latte filter',
				$run3,
				'the unedited consuming template must be reanalysed once its {templateType} class '
				. 'gains a @filter tag - a stale cached result here is exactly the gap this test guards '
				. 'against: ' . $run3,
			);
		} finally {
			FileSystem::delete($scratch);
		}
	}

	private function classSource(string $fqcn, bool $tagged): string
	{
		$parts = explode('\\', $fqcn);
		$class = array_pop($parts);
		$namespace = implode('\\', $parts);
		$doc = $tagged ? "\t/**\n\t * @filter\n\t */\n" : '';

		return "<?php declare(strict_types = 1);\n\n"
			. "namespace $namespace;\n\n"
			. "final class $class\n"
			. "{\n\n"
			. $doc
			. "\tpublic function probeMethod(int \$a): string\n"
			. "\t{\n"
			. "\t\treturn (string) \$a;\n"
			. "\t}\n\n"
			. "}\n";
	}

	private function spawn(string $projectRoot, string $srcDir, string $classFile, string $tmpDir): string
	{
		// Outside tests/: since 2.3.6 PHPStan tracks the files of the project's Composer autoload entries, and a probe
		// written and deleted there races every analysis spawned meanwhile.
		$autoloader = dirname($classFile) . '/autoload.php';
		FileSystem::write($autoloader, <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	$file = __DIR__ . '/' . substr($class, (int) strrpos($class, '\\') + 1) . '.php';
	if (is_file($file)) {
		require_once $file;
	}
});

PHP);
		$isolated = LattePhpstanConfig::create(
			self::REAL_CONFIG_PATH,
			[$srcDir, $classFile],
			$tmpDir,
			[],
			[$autoloader],
		);

		$process = new Process(
			[
				PHP_BINARY,
				$projectRoot . '/' . VendorDirectory::name() . '/bin/phpstan',
				'analyse',
				'--no-progress',
				'--level=8',
				'--error-format=raw',
				'-c',
				$isolated->getConfigPath(),
			],
			$projectRoot,
		);
		$process->setTimeout(120.0);
		$process->run();

		$output = str_replace($projectRoot . '/', '', $process->getOutput());

		return $output === '' ? '(no errors)' : $output;
	}

}
