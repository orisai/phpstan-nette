<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Tree;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;

// A template value assigned a child is typed by PHPStan's scope inside the Latte trace, so the read is typed by the
// component tree from within that trace: the class the factory's callee builds, not the factory's declared Control.
final class ComponentReadInTemplateSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('component-read-in-template');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testTheTemplateValueHasTheClassTheTreeAnswers(): void
	{
		$this->project->write('src/TemplateLeafControl.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Corpus;

use Nette\Application\UI\Control;

final class TemplateLeaf extends Control
{

}

final class TemplateLeafMaker
{

	public function make(): Control
	{
		return new TemplateLeaf();
	}

}

final class TemplateLeafControl extends Control
{

	protected function createComponentLeaf(): Control
	{
		return (new TemplateLeafMaker())->make();
	}

	public function render(): void
	{
		$this->template->leaf = $this['leaf'];
		$this->template->render(__DIR__ . '/leaf.latte');
	}

}

PHP);
		$this->project->write('src/leaf.latte', "{\$leaf->first()}\n");

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if ($message['identifier'] === 'method.notFound') {
				$findings[] = $message['line'] . ' ' . $message['message'];
			}
		}

		self::assertSame(['1 Call to an undefined method Corpus\TemplateLeaf::first().'], $findings);
	}

}
