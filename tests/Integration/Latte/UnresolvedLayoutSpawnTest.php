<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function explode;
use function sort;
use function strpos;

/** What a layout the analysis does not know would give a block is possibly missing, never certainly. */
final class UnresolvedLayoutSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('unresolved-layout');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testALayoutTheTemplateNames(): void
	{
		$block = "{block content}{\$title}{include side}{/block}\n";
		$this->project->write('src/dynamic.latte', "{varType string \$file}\n{layout \$file}\n" . $block);
		$this->project->write('src/missing.latte', "{layout 'gone.latte'}\n" . $block);
		$this->project->write('src/known.latte', "{layout 'layout.latte'}\n" . $block);
		$this->project->write('src/layout.latte', "{include content}\n");
		$this->project->write('src/nested.latte', "{layout 'missing.latte'}\n{block inner}{\$title}{/block}\n");
		$this->project->write(
			'src/root.latte',
			"{include 'dynamic.latte', file: 'a'}{include 'missing.latte'}{include 'known.latte'}{include 'nested.latte'}\n",
		);

		self::assertSame([
			"dynamic.latte:3 Block 'side' might not exist.",
			'dynamic.latte:3 Variable $title might not be defined.',
			"known.latte:2 Block 'side' is not reachable from 'src/known.latte'.",
			'known.latte:2 Undefined variable: $title',
			"missing.latte:2 Block 'side' might not exist.",
			'missing.latte:2 Variable $title might not be defined.',
			'nested.latte:2 Variable $title might not be defined.',
		], $this->findings());
	}

	public function testALayoutThePresenterSets(): void
	{
		$this->writePresenter('Dynamic', '$this->setLayout($file);');
		$this->writePresenter('Missing', "\$this->setLayout('gone');");
		$this->writePresenter('None', '');
		$this->writePresenter('Off', '$this->setLayout($file);', "{layout none}\n");

		self::assertSame([
			'Dynamic.default.latte Variable $title might not be defined.',
			'DynamicPresenter.php Template file discovery is opaque.',
			'Missing.default.latte Variable $title might not be defined.',
			'MissingPresenter.php Template file discovery is opaque.',
			'None.default.latte Undefined variable: $title',
			'Off.default.latte Undefined variable: $title',
			'OffPresenter.php Template file discovery is opaque.',
		], $this->findings(false));
	}

	private function writePresenter(string $name, string $body, string $head = ''): void
	{
		$this->project->write('src/Presenters/' . $name . 'Presenter.php', <<<PHP
<?php declare(strict_types = 1);

namespace App\\Presenters;

use Nette\\Application\\UI\\Presenter;

final class {$name}Presenter extends Presenter
{

	public function renderDefault(string \$file): void
	{
		{$body}
	}

}

PHP);
		$this->project->write(
			'src/Presenters/templates/' . $name . '.default.latte',
			$head . "{block content}{\$title}{/block}\n",
		);
	}

	/**
	 * @return list<string>
	 */
	private function findings(bool $withLine = true): array
	{
		$this->project->write('mapping.php', <<<'PHP'
<?php declare(strict_types = 1);

return [
	'scratch' => new class extends \Nette\DI\Container {

		public function getByType(string $type, bool $throw = true): ?object
		{
			$factory = new \Nette\Application\PresenterFactory();
			$factory->setMapping(['*' => 'App\Presenters\*Presenter']);

			return $factory instanceof $type ? $factory : null;
		}

	},
];

PHP);
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => [
					'enabled' => true,
					'discovery' => ['enabled' => true],
					'templateFactoryContainerLoader' => 'mapping.php',
				]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$identifier = (string) $message['identifier'];
			if (
				$identifier === 'variable.undefined'
				|| strpos($identifier, 'nknownBlock') !== false
				|| strpos($identifier, 'Opaque') !== false
			) {
				$findings[] = basename($message['file']) . ($withLine ? ':' . $message['line'] : '') . ' '
					. explode(' | ', $message['message'])[0];
			}
		}

		sort($findings);

		return $findings;
	}

}
