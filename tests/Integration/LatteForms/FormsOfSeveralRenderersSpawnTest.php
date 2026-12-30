<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function sort;

/** A variable holding the form of any of the controls rendering the template reads the children of each. */
final class FormsOfSeveralRenderersSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('forms-of-renderers');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAChildOfAContainerOfEachForm(): void
	{
		$this->control('First', 'addSubmit');
		$this->control('Second', 'addText');
		$this->project->write(
			'src/grid.latte',
			"{\$filter['edit']['submit']->getName()}\n{\$filter['edit']['nope']->getName()}\n",
		);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'projectType' => 'closed',
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$findings[] = basename(
				$message['file'],
			) . ":{$message['line']} {$message['identifier']} {$message['message']}";
		}

		sort($findings);
		self::assertSame(
			["grid.latte:2 orisai.nette.component.noSuchComponent Form component 'nope' does not exist."],
			$findings,
		);
	}

	private function control(string $name, string $add): void
	{
		$this->project->write("src/$name.php", <<<PHP
<?php declare(strict_types = 1);

final class $name extends Nette\\Application\\UI\\Control
{

	public function render(): void
	{
		\$template = \$this->getTemplate();
		\$template->setFile(__DIR__ . '/grid.latte');
		\$template->filter = \$this['filter'];
		\$template->render();
	}

	protected function createComponentFilter(): Nette\\Application\\UI\\Form
	{
		\$form = new Nette\\Application\\UI\\Form();
		\$form->addContainer('edit')->$add('submit');

		return \$form;
	}

}

PHP);
	}

}
