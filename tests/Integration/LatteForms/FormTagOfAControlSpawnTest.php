<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function sprintf;

final class FormTagOfAControlSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('form-tag-of-a-control');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testAFormControlIsNoForm(): void
	{
		$this->project->write('src/Widget.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;

final class Widget extends Nette\Application\UI\Control
{

	private TextInput $control;

	private IComponent $component;

	public function __construct(TextInput $control, IComponent $component)
	{
		$this->control = $control;
		$this->component = $component;
	}

	protected function createComponentCreated(): IComponent
	{
		return new TextInput();
	}

	protected function createComponentDeclared(): TextInput
	{
		return $this->control;
	}

	protected function createComponentAny(): IComponent
	{
		return $this->component;
	}

	protected function createComponentEither(): IComponent
	{
		return rand(0, 1) === 1 ? new TextInput() : new Form();
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/Widget.latte');
		$template->render();
	}

}
PHP);
		$this->project->write(
			'src/Widget.latte',
			"{form created}{/form}\n{form declared}{/form}\n{form any}{input a}{/form}\n{form either}{/form}\n",
		);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => 'closed',
				'fileExtensions' => ['php', 'latte'],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => ['enabled' => true, 'storePath' => $this->project->path('discovery')],
						],
					],
				],
			],
			['src'],
		);

		self::assertSame([], $result['errors']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			if (basename($message['file']) === 'Widget.latte') {
				$findings[] = sprintf('%d %s', $message['line'], $message['message']);
			}
		}

		self::assertSame(
			[
				"1 Component 'created' is not a form (Widget).",
				"2 Component 'declared' is not a form (Widget).",
				"3 Form 'any' is not known: the names in it are not checked.",
			],
			$findings,
		);
	}

}
