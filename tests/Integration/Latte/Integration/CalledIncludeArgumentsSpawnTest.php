<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function preg_replace;
use function sort;
use function str_replace;

// An unpacked or key argument calling a method is typed by the method's declared return where the receiver is one
// class: a sealed shape provides its keys certainly, an optional key possibly, a general array or a return depending on
// the arguments proves nothing and opens the set.
final class CalledIncludeArgumentsSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('called-include-arguments');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testCalledArgumentsAreTypedByTheDeclaredReturn(): void
	{
		$this->project->write('src/ScratchArgs.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchArgs
{

	/** @return array{x: int} */
	public function proven(): array
	{
		return ['x' => 1];
	}

	/** @return array{x?: string} */
	public function optional(): array
	{
		return [];
	}

	/** @return array<string, string> */
	public function general(): array
	{
		return [];
	}

	/**
	 * @template T of array<string, mixed>
	 * @param T $args
	 * @return T
	 */
	public function same(array $args): array
	{
		return $args;
	}

	/** @return 'x' */
	public function key(): string
	{
		return 'x';
	}

	/** @return array{x: string} */
	public static function helper(): array
	{
		return ['x' => 'a'];
	}

}

PHP);
		$this->project->write('src/part.latte', "{parameters string \$x}\n{\$x}\n");
		$this->project->write(
			'src/calls.latte',
			"{varType ScratchArgs \$a}\n"
				. "{include 'part.latte', ...\$a->proven()}\n"
				. "{include 'part.latte', ...\$a->optional()}\n"
				. "{include 'part.latte', ...\$a->general()}\n"
				. "{include 'part.latte', ...\$a->same(['x' => 1])}\n"
				. "{include 'part.latte', ...ScratchArgs::helper()}\n"
				. "{include 'part.latte', (\$a->key()) => 'y'}\n"
				. "{include 'part.latte', (\$a->key()) => 1}\n"
				. "{define blk, int \$x}{\$x}{/define}\n"
				. "{include blk, ...ScratchArgs::helper()}\n"
				. "{include blk, ...\$a->proven()}\n",
		);

		self::assertSame(
			[
				'calls.latte:10 argument.type Parameter #2 $x of method LatteTpl_src_calls_latte::blockBlk() expects int, string given.',
				"calls.latte:10 orisai.nette.latte.includeTypeMismatch Variable \$x provided as string does not match declared type int in 'src/calls.latte#blk'.",
				"calls.latte:2 orisai.nette.latte.includeTypeMismatch Variable \$x provided as int does not match declared type string in 'src/part.latte'.",
				"calls.latte:3 orisai.nette.latte.includePossiblyMissingVariable Include target 'src/part.latte' requires variable \$x (string) that might not be provided. | This include unpacks \$a->optional() (array{x?: string}), which might not have the key 'x', and it has no default.",
				"calls.latte:4 orisai.nette.latte.includePossiblyMissingVariable Include target 'src/part.latte' requires variable \$x (string) that might not be provided. | This include unpacks \$a->general() (array<string, string>), whose keys are not known, and it has no default.",
				"calls.latte:5 orisai.nette.latte.includePossiblyMissingVariable Include target 'src/part.latte' requires variable \$x (string) that might not be provided. | This include unpacks \$a->same(['x' => 1]) (mixed), whose keys are not known, and it has no default.",
				"calls.latte:8 orisai.nette.latte.includeTypeMismatch Variable \$x provided as int does not match declared type string in 'src/part.latte'.",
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
			$findings[] = (string) preg_replace(
				'~LatteTpl_(\w+)_[0-9a-f]{8}::~',
				'LatteTpl_$1::',
				str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
					. ' ' . $message['identifier'] . ' ' . $message['message'],
			);
		}

		sort($findings);

		return $findings;
	}

}
