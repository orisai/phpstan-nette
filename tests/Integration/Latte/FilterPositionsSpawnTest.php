<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function array_keys;
use function array_map;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function preg_match;
use function range;
use function sort;

/**
 * The number of a parameter in a finding on a filter or a function of Latte is the place its argument has in the
 * template: the filtered value is the first one, the arguments after `:` follow.
 */
final class FilterPositionsSpawnTest extends BaseTestCase
{

	private const ARGUMENTS = 4;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('filter-positions');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/** Each argument is an object of a class naming its place, which no stock parameter takes. */
	public function testEveryStockFilterAndFunctionCountsAsTheTemplateDoes(): void
	{
		$callables = TestAdapter::create()->defaultCallables();
		$filters = [...array_keys($callables->getFilters()), 'translate', 'modifyDate', 'slice'];
		$functions = array_keys($callables->getFunctions());
		sort($filters);
		sort($functions);

		$places = range(1, self::ARGUMENTS);
		$templates = [];
		foreach ($places as $count) {
			$values = array_map(static fn (int $place): string => "\$p$place", array_slice($places, 0, $count));
			$arguments = $count === 1 ? '' : ': ' . implode(', ', array_slice($values, 1));
			// Latte refuses some filters in a tag or in a block, which leaves nothing else of the file to check.
			foreach ($filters as $filter) {
				$templates["$filter-tag"][] = "{=\$p1|$filter$arguments|noescape}";
				$templates["$filter-block"][] = "{block|$filter$arguments}a{/block}";
			}

			foreach ($functions as $function) {
				$templates["$function-function"][] = "{=$function(" . implode(', ', $values) . ')}';
			}
		}

		$types = implode('', array_map(static fn (int $place): string => "{varType Place$place \$p$place}", $places));
		foreach ($templates as $name => $lines) {
			$this->project->write("src/$name.latte", $types . "\n" . implode("\n", $lines) . "\n");
		}

		$this->project->write('classes.php', "<?php declare(strict_types = 1);\n" . implode('', array_map(
			static fn (int $place): string => "\nfinal class Place$place\n{\n\n}\n",
			$places,
		)));

		$wrong = [];
		$counted = [];
		foreach ($this->messages() as $message) {
			if (preg_match('~^Parameter .+ of (\||function )(\w+) expects .+ given\.$~s', $message, $match) !== 1) {
				continue;
			}

			$counted[$match[1] . $match[2]] = true;
			preg_match('~^Parameter #(\d+) ~', $message, $number);
			preg_match('~, .*\bPlace(\d)\b.* given\.$~', $message, $given);
			if (($number[1] ?? null) !== ($given[1] ?? '1')) {
				$wrong[] = $message;
			}
		}

		self::assertSame([], array_values(array_unique($wrong)));
		self::assertGreaterThan(20, count($counted));
	}

	/**
	 * @return list<string>
	 */
	private function messages(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'level' => 'max',
				'fileExtensions' => ['php', 'latte'],
				'scanFiles' => [$this->project->path('classes.php')],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		return array_map(static fn (array $message): string => $message['message'], $result['messages']);
	}

}
