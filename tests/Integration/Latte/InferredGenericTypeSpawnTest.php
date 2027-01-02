<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function dirname;
use function sort;

/** A generic class without its types is reported in the template writing it, not in one whose variable it was inferred for. */
final class InferredGenericTypeSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('inferred-generic-type');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testOnlyATypeTheTemplateWritesIsReported(): void
	{
		$this->project->write('src/Grid.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @template T of object
 */
abstract class Grid extends Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

}

/** @extends Grid<stdClass> */
final class FirstGrid extends Grid
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/grid.latte');
		$template->render();
	}

}

/** @extends Grid<ArrayObject<int, int>> */
final class SecondGrid extends Grid
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/grid.latte');
		$template->render();
	}

}

PHP);
		$this->project->write(
			'src/grid.latte',
			"{\$control->getName()}\n{define own, \$untyped}{/define}\n{define row, Grid \$grid}{/define}\n{include own, \$control}\n",
		);
		$this->project->write('src/parameters.latte', "{parameters Grid \$grid}\n{\$grid->getName()}\n");
		$this->project->write(
			'src/stated.latte',
			"{varType Grid<stdClass> \$grid}\n{\$grid->getName()}\n{define own, \$row}{varType Grid<stdClass> \$row}{\$row->getName()}{/define}\n",
		);
		$this->project->write('src/written.latte', "{varType Grid \$grid}\n{\$grid->getName()}\n");

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [dirname(__DIR__, 3) . '/tests/autoload.php', $this->project->path('src/Grid.php')],
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if ($message['identifier'] === 'missingType.generics') {
				$findings[] = basename($message['file']) . ' ' . $message['message'];
			}
		}

		sort($findings);
		// Latte 2 parses no types of a generic class in {define} and {parameters}.
		$ofTags = InstalledVersionsGuard::latteMajor() === 2
			? []
			: [
				'grid.latte Block row has parameter $grid with generic class Grid but does not specify its types: T',
				'parameters.latte File has parameter $grid with generic class Grid but does not specify its types: T',
			];
		self::assertSame([
			...$ofTags,
			'written.latte File has parameter $grid with generic class Grid but does not specify its types: T',
		], $findings);
	}

}
