<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function sort;
use function str_replace;

// An unpacked or key argument calling a PHP function on literals and the includer's variables, or adding arrays, is
// typed as PHPStan types it with the variables' types: a sealed shape provides its keys certainly, an optional key
// possibly, a general array opens the set; a function of the project, or one reading the calling scope, proves nothing.
final class CalledFunctionIncludeArgumentsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('called-function-include-arguments');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testFunctionCallsAreTypedAsPhpstanTypesThem(): void
	{
		$this->project->write('src/functions.php', <<<'PHP'
<?php declare(strict_types = 1);

/** @return array{a: int, b: int} */
function scratchArgs(): array
{
	return ['a' => 1, 'b' => 2];
}
PHP);
		$this->project->write('src/part.latte', "{parameters int \$a, int \$b}\n{\$a}{\$b}\n");
		$this->project->write(
			'src/calls.latte',
			"{varType array{a: int} \$p}\n"
				. "{varType array{b: string} \$q}\n"
				. "{varType array<string, int> \$r}\n"
				. "{include 'part.latte', ...array_merge(\$p, \$q)}\n"
				. "{include 'part.latte', ...array_merge(\$p, ['b' => 1])}\n"
				. "{include 'part.latte', ...['b' => 1] + \$p}\n"
				. "{include 'part.latte', ...array_filter(['a' => 1, 'b' => 0])}\n"
				. "{include 'part.latte', ...array_merge(\$p, \$r)}\n"
				. "{include 'part.latte', ...compact('p'), b: 1}\n"
				. "{include 'part.latte', ...scratchArgs()}\n"
				. "{include 'part.latte', ...\$p, (strtolower('B')) => 'x'}\n"
				. "{include 'part.latte', (expand) array_merge(\$p, \$q)}\n",
		);

		self::assertSame(
			[
				"calls.latte:10 orisai.nette.latte.includePossiblyMissingVariable Include target 'src/part.latte' requires variable \$a (int) that might not be provided. | This include unpacks scratchArgs() (mixed), whose keys are not known, and it has no default.",
				"calls.latte:10 orisai.nette.latte.includePossiblyMissingVariable Include target 'src/part.latte' requires variable \$b (int) that might not be provided. | This include unpacks scratchArgs() (mixed), whose keys are not known, and it has no default.",
				"calls.latte:11 orisai.nette.latte.includeTypeMismatch Variable \$b provided as string does not match declared type int in 'src/part.latte'.",
				"calls.latte:12 orisai.nette.latte.includeTypeMismatch Variable \$b provided as string does not match declared type int in 'src/part.latte'.",
				"calls.latte:4 orisai.nette.latte.includeTypeMismatch Variable \$b provided as string does not match declared type int in 'src/part.latte'.",
				"calls.latte:7 orisai.nette.latte.includeMissingVariable Include target 'src/part.latte' requires variable \$b (int) that is not provided and has no default.",
				"calls.latte:8 orisai.nette.latte.includePossiblyMissingVariable Include target 'src/part.latte' requires variable \$a (int) that might not be provided. | This include unpacks array_merge(\$p, \$r) (mixed), whose keys are not known, and it has no default.",
				"calls.latte:8 orisai.nette.latte.includePossiblyMissingVariable Include target 'src/part.latte' requires variable \$b (int) that might not be provided. | This include unpacks array_merge(\$p, \$r) (mixed), whose keys are not known, and it has no default.",
				"calls.latte:9 orisai.nette.latte.includePossiblyMissingVariable Include target 'src/part.latte' requires variable \$a (int) that might not be provided. | This include unpacks compact('p') (mixed), whose keys are not known, and it has no default.",
			],
			$this->analyse(),
		);
	}

	/**
	 * @return list<string>
	 */
	private function analyse(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'phpVersion' => 80100,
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

		return $findings;
	}

}
