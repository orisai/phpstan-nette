<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteComponent;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function dirname;
use function sprintf;
use function str_replace;
use function strpos;

// The tip of a template's component read names the renderers the child is missing on, how many hold it, and then what may
// add it to those lacking it (in a closed project an add in a method nothing calls is none). In an open project the
// renderers extending the abstract class rendering the template are its subclasses: the read is the class's own, its tip
// the one a read in the class gives; renderers extending no other renderer keep the per-renderer tip.
final class TemplateComponentTipsSpawnTest extends BaseTestCase
{

	private const RENDERING = <<<'PHP'

	public function formatTemplateClass(): ?string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/widget.latte');
		$template->render();
	}

PHP;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('template-component-tips');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	/**
	 * @return iterable<string, array{string, bool, list<string>}>
	 */
	public static function dataProjectTypes(): iterable
	{
		yield 'closed' => [
			'closed',
			true,
			[
				"widget.latte:1 orisai.nette.component.possiblyNoSuchComponent Component 'extra' may not exist on TipBaseWidget."
					. ' | 1 of the 2 renderers of the template holds it; it is missing on TipWidgetB. Check'
					. " {ifset \$control['extra']} before reading it.",
				"widget.latte:2 orisai.nette.component.noSuchComponent Component 'nope' does not exist on TipBaseWidget."
					. ' | No renderer of the template holds it, and none declares its factory. The template is rendered by'
					. ' TipWidgetA, TipWidgetB.',
				"widget.latte:3 orisai.nette.component.possiblyNoSuchComponent Component 'wired' may not exist on"
					. ' TipBaseWidget. | 1 of the 2 renderers of the template holds it; it is missing on TipWidgetB. Check'
					. " {ifset \$control['wired']} before reading it.",
				"widget.latte:4 orisai.nette.component.noSuchComponent Component 'outer' does not exist on TipBaseWidget."
					. ' | No renderer of the template holds it, and none declares its factory. The template is rendered by'
					. ' TipWidgetA, TipWidgetB.',
			],
		];

		yield 'open' => [
			'open',
			true,
			[
				"widget.latte:1 orisai.nette.component.possiblyNoSuchComponent Component 'extra' may not exist on TipBaseWidget."
					. ' | The container may hold children the analysis does not name: the subclass TipWidgetA declares'
					. ' createComponentExtra(); a subclass may declare its factory. Check {ifset $control[\'extra\']} before'
					. ' reading it, or type the value as the subclass declaring it.',
				"widget.latte:2 orisai.nette.component.possiblyNoSuchComponent Component 'nope' may not exist on TipBaseWidget."
					. ' | The container may hold children the analysis does not name: a subclass may declare its factory.'
					. " Check {ifset \$control['nope']} before reading it, or type the value as the subclass declaring it.",
				"widget.latte:3 orisai.nette.component.possiblyNoSuchComponent Component 'wired' may not exist on"
					. ' TipBaseWidget. | The container may hold children the analysis does not name: the subclass TipWidgetA'
					. ' declares createComponentWired(); TipWiring::wire() adds it; a subclass may declare its factory. Check'
					. " {ifset \$control['wired']} before reading it, or type the value as the subclass declaring it.",
				"widget.latte:4 orisai.nette.component.possiblyNoSuchComponent Component 'outer' may not exist on"
					. ' TipBaseWidget. | The container may hold children the analysis does not name: TipWiring::wire() adds it;'
					. " a subclass may declare its factory. Check {ifset \$control['outer']} before reading it, or type the"
					. ' value as the subclass declaring it.',
			],
		];

		yield 'open, unrelated renderers' => [
			'open',
			false,
			[
				"widget.latte:1 orisai.nette.component.possiblyNoSuchComponent Component 'extra' may not exist on Nette\\Application\\UI\\Control."
					. ' | 1 of the 2 renderers of the template holds it; it is missing on TipWidgetB. Check'
					. " {ifset \$control['extra']} before reading it.",
				"widget.latte:2 orisai.nette.component.noSuchComponent Component 'nope' does not exist on Nette\\Application\\UI\\Control."
					. ' | No renderer of the template holds it, and none declares its factory. The template is rendered by'
					. ' TipWidgetA, TipWidgetB.',
				"widget.latte:3 orisai.nette.component.possiblyNoSuchComponent Component 'wired' may not exist on"
					. ' Nette\\Application\\UI\\Control. | 1 of the 2 renderers of the template holds it; it is missing on TipWidgetB. Something'
					. " else may add it there: TipWiring::wire() adds it. Check {ifset \$control['wired']} before reading it.",
				"widget.latte:4 orisai.nette.component.possiblyNoSuchComponent Component 'outer' may not exist on"
					. ' Nette\\Application\\UI\\Control. | None of the 2 renderers of the template, TipWidgetA, TipWidgetB, declares its factory.'
					. " Something else may add it there: TipWiring::wire() adds it. Check {ifset \$control['outer']} before"
					. ' reading it.',
			],
		];
	}

	/**
	 * @param list<string> $expected
	 *
	 * @dataProvider dataProjectTypes
	 */
	public function testTheTipNamesTheRenderersMissingTheChild(
		string $projectType,
		bool $related,
		array $expected
	): void
	{
		$header = static fn (string $class): string => sprintf(
			"<?php declare(strict_types = 1);\n\nfinal class %s extends %s\n{\n%s",
			$class,
			$related ? 'TipBaseWidget' : 'Nette\\Application\\UI\\Control',
			$related ? '' : self::RENDERING,
		);
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/TipChild.php', <<<'PHP'
<?php declare(strict_types = 1);

final class TipChild extends Nette\Application\UI\Control
{

	public function render(): void
	{
	}

}

PHP);
		$this->project->write(
			'src/TipBaseWidget.php',
			"<?php declare(strict_types = 1);\n" . ($related
				? "\nabstract class TipBaseWidget extends Nette\\Application\\UI\\Control\n{\n" . self::RENDERING . "\n}\n"
				: ''),
		);
		$this->project->write('src/TipWidgetA.php', $header('TipWidgetA') . <<<'PHP'

	protected function createComponentExtra(): TipChild
	{
		return new TipChild();
	}

	protected function createComponentWired(): TipChild
	{
		return new TipChild();
	}

}

PHP);
		$this->project->write('src/TipWidgetB.php', $header('TipWidgetB') . <<<'PHP'
}

PHP);
		$this->project->write('src/TipWiring.php', <<<'PHP'
<?php declare(strict_types = 1);

final class TipWiring
{

	public function wire(TipWidgetB $widget): void
	{
		$widget->addComponent(new TipChild(), 'wired');
		$widget->addComponent(new TipChild(), 'outer');
	}

}

PHP);
		$this->project->write(
			'src/widget.latte',
			"{control extra}\n{control nope}\n{control wired}\n{control outer}\n",
		);

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => $projectType,
				'fileExtensions' => ['php', 'latte'],
				'bootstrapFiles' => [
					dirname(__DIR__, 3) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'storePath' => $this->project->path('discovery'),
							],
						],
					],
				],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['identifier'], 'orisai.nette.component.') !== 0) {
				continue;
			}

			$file = str_replace($this->project->path('src') . '/', '', $message['file']);
			$findings[] = $file . ':' . $message['line'] . ' ' . $message['identifier'] . ' ' . $message['message']
				. ' | ' . $this->project->tipOf($message['file'], $message['line'], $message['message']);
		}

		self::assertSame($expected, $findings);
	}

}
