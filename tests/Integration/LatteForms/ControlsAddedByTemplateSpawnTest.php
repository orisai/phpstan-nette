<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function sort;

/** A control the template itself adds is there after the add, and possibly there wherever the add is not sure to run. */
final class ControlsAddedByTemplateSpawnTest extends BaseTestCase
{

	private const TEMPLATES = [
		'before' => "{do \$form->addText('late')}\n{\$form['late']->getName()}\n{\$form['nope']->getName()}\n",
		'offset' => "{do \$form['late'] = new Nette\\Forms\\Controls\\TextInput()}\n{\$form['late']->getName()}\n",
		'component' => "{do \$form->addComponent(new Nette\\Forms\\Controls\\TextInput(), 'late')}\n{\$form['late']->getName()}\n",
		'container' => "{do \$form['box']->addText('late')}\n{\$form['box']['late']->getName()}\n{\$form['box']['nope']->getName()}\n",
		'sometimes' => "{if \$flag}{do \$form->addText('late')}{/if}\n{\$form['late']->getName()}\n",
		'caught' => "{if \$flag}{do \$form->addText('late')}{/if}\n{try}{\$form['late']->getName()}{/try}\n",
		'computed' => "{foreach \$names as \$n}{do \$form->addText(\$n)}{/foreach}\n{\$form['late']->getName()}\n",
		'elsewhere' => "{var \$names['late'] = 'x'}\n{\$form['late']->getName()}\n",
	];

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('controls-of-template');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAReadOfAControlTheTemplateAdds(): void
	{
		foreach (self::TEMPLATES as $name => $template) {
			$this->control($name);
			$this->project->write("src/$name.latte", "{form f}\n$template{/form}\n");
		}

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
			$findings[] = basename($message['file'], '.latte')
				. ":{$message['line']} {$message['identifier']} {$message['message']}";
		}

		sort($findings);
		self::assertSame(
			[
				"before:4 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
				"computed:3 orisai.nette.component.possiblyNoSuchComponent Form component 'late' may not exist.",
				"container:4 orisai.nette.component.noSuchComponent Form component 'nope' does not exist.",
				"elsewhere:3 orisai.nette.component.noSuchComponent Form component 'late' does not exist.",
				"sometimes:3 orisai.nette.component.possiblyNoSuchComponent Form component 'late' may not exist.",
			],
			$findings,
		);
	}

	private function control(string $name): void
	{
		$this->project->write("src/Control$name.php", <<<PHP
<?php declare(strict_types = 1);

final class Control$name extends Nette\\Application\\UI\\Control
{

	public function render(): void
	{
		\$template = \$this->getTemplate();
		\$template->setFile(__DIR__ . '/$name.latte');
		\$template->flag = random_int(0, 1) === 1;
		\$template->names = [(string) random_int(0, 9)];
		\$template->render();
	}

	protected function createComponentF(): Nette\\Application\\UI\\Form
	{
		\$form = new Nette\\Application\\UI\\Form();
		\$form->addContainer('box')->addText('in');

		return \$form;
	}

}

PHP);
	}

}
