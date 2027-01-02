<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Latte\Essential\Nodes\IncludeBlockNode;
use ReflectionProperty;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function class_exists;
use function explode;
use function sort;
use function strpos;

/**
 * `{include parent}` renders the block of a layout or an import, `{include this}` the block it is in.
 */
final class EnclosingBlockIncludeSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('enclosing-block-include');
		$this->project->write('mapping-loader.php', <<<'PHP'
<?php declare(strict_types = 1);

return [
	'scratch' => new class extends \Nette\DI\Container {

		public function getByType(string $type, bool $throw = true): ?object
		{
			$factory = new \Nette\Application\PresenterFactory();
			$factory->setMapping(['*' => '*Presenter']);

			return $factory instanceof $type ? $factory : null;
		}

	},
];

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheParentIsLookedForInTheLayoutTheImportsAndTheEmbeddedTemplate(): void
	{
		$this->project->write('src/PagePresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PagePresenter extends Nette\Application\UI\Presenter
{

	public function renderDefault(): void
	{
	}

	public function renderDeclared(): void
	{
	}

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

}

PHP);
		$this->project->write(
			'src/templates/@layout.latte',
			"{block head}{/block}{include content}\n{define own}{include parent}{/define}\n",
		);
		$this->project->write(
			'src/templates/Page/default.latte',
			"{import 'blocks.latte'}\n"
				. "{block head}{include parent}{/block}\n"
				. "{block content}{block}{include parent}{/block}{/block}\n"
				. "{block imported}{include parent}{include this}{/block}\n"
				. "{embed 'card.latte'}{block card}{include parent}{/block}{/embed}\n",
		);
		$this->project->write(
			'src/templates/Page/declared.latte',
			"{layout '../@layout.latte'}\n{block head}{include parent}{/block}\n{block content}{/block}\n",
		);
		$this->project->write(
			'src/templates/Page/blocks.latte',
			"{block imported}{/block}\n{define head}{include parent}{/define}\n{define alone}{include parent}{/define}\n",
		);
		$this->project->write('src/templates/Page/card.latte', "{block card}{/block}\n");

		self::assertSame(
			[
				"@layout.latte:2 orisai.nette.latte.unknownBlock Block 'own' of 'src/templates/@layout.latte' has no parent: no layout or imported template defines it.",
				"blocks.latte:3 orisai.nette.latte.unknownBlock Block 'alone' of 'src/templates/Page/blocks.latte' has no parent: no layout or imported template defines it.",
				"default.latte:3 orisai.nette.latte.unknownBlock Block 'content' of 'src/templates/Page/default.latte' has no parent: no layout or imported template defines it.",
			],
			$this->analyse(),
		);
	}

	public function testTheBlockOfANAttributeIsTheOneItsElementIsIn(): void
	{
		$this->project->write(
			'src/page.latte',
			"<br n:block=first>\n"
				. "{include 'page.latte'}\n"
				. "<div n:block=second><p n:inner-block=third><br>a</p>{include parent}</div>\n"
				. "{define fourth}<p n:block=fifth>a</p>{if true}<p>{/if}{include parent}{/define}\n",
		);

		self::assertSame(
			[
				"page.latte:3 orisai.nette.latte.unknownBlock Block 'second' of 'src/page.latte' has no parent: no layout or imported template defines it.",
				"page.latte:4 orisai.nette.latte.unknownBlock Block 'fourth' of 'src/page.latte' has no parent: no layout or imported template defines it.",
			],
			$this->analyse(),
		);
	}

	public function testTheParentMayExistInWhatIsNotKnown(): void
	{
		$this->project->write('src/unreached.latte', "{define some}{include parent}{/define}\n");
		$this->project->write(
			'src/page.latte',
			"{varType string \$layout}{layout \$layout}{block some}{include parent}{include 'page.latte'}{/block}\n",
		);

		self::assertSame(
			[
				'page.latte:1 orisai.nette.latte.dynamicExtends Include target cannot be determined statically.',
				"page.latte:1 orisai.nette.latte.possiblyUnknownBlock Block 'some' might have no parent.",
				"unreached.latte:1 orisai.nette.latte.possiblyUnknownBlock Block 'some' might have no parent.",
			],
			$this->analyse(false),
		);
	}

	public function testTheParentOfABlockNamedAtRuntimeIsNotKnown(): void
	{
		if (
			!class_exists(IncludeBlockNode::class)
			|| strpos((string) (new ReflectionProperty(IncludeBlockNode::class, 'name'))->getType(), '?') === false
		) {
			self::markTestSkipped('This Latte has no parent of a block named at runtime.');
		}

		$this->project->write(
			'src/page.latte',
			"{foreach ['a', 'b'] as \$i}{block \$i}{include parent}\n{include this}{/block}{/foreach}\n",
		);

		self::assertSame(
			[
				'page.latte:1 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
				'page.latte:2 orisai.nette.latte.dynamicInclude Include target cannot be determined statically.',
			],
			$this->analyse(),
		);
	}

	/**
	 * @return list<string>
	 */
	private function analyse(bool $discovery = true): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => [
					'enabled' => true,
					'discovery' => ['enabled' => $discovery, 'storePath' => $this->project->path('discovery')],
					'templateFactoryContainerLoader' => $this->project->path('mapping-loader.php'),
				]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$identifier = (string) $message['identifier'];
			if (
				strpos($identifier, 'Block') !== false
				|| strpos($identifier, 'dynamic') !== false
				|| strpos($identifier, 'rror') !== false
			) {
				$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $identifier . ' '
					. explode(' | ', $message['message'])[0];
			}
		}

		sort($findings);

		return $findings;
	}

}
