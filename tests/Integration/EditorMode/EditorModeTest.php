<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\EditorMode;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Rule\LatteSiteScopeWriterRule;
use RuntimeException;
use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function array_keys;
use function array_values;
use function glob;
use function str_replace;

/**
 * An edit held by an editor is reported as the same edit saved to the disk, at the file of the project, and leaves
 * nothing behind for the runs after.
 */
final class EditorModeTest extends LatteInvalidationMatrixCase
{

	private const Copy = 'editor/unsaved';

	/**
	 * @return iterable<string, array{string, array<string, string>, string|null}>
	 */
	public static function provideEdits(): iterable
	{
		yield 'the control rendering a template' => [
			'EditorControl.php',
			["\$this->template->title = 'title';" => '$this->template->headline = 1;'],
			'editor.latte',
		];

		yield 'a method the render method calls in another file' => [
			'EditorTitles.php',
			["return 'title';" => 'return [];', ': string' => ': array'],
			null,
		];

		yield 'a trait assigning a variable' => [
			'EditorAssigns.php',
			["\$this->template->shared = 'shared';" => ''],
			'editor.latte',
		];

		yield 'a template' => ['editor.latte', ['{$title}' => '{$titel}'], 'editor.latte'];
		yield 'a template including another' => ['editor.latte', ["'part.latte', of => 1" => "'part.latte'"], 'part.latte'];
		yield 'a template included by another' => ['part.latte', ['{$of}' => '{$off}'], 'part.latte'];
		yield 'a template including a missing one' => ['editor.latte', ['part.latte' => 'absent.latte'], 'editor.latte'];
		yield 'the path of the template' => ['EditorControl.php', ['editor.latte' => 'absent.latte'], 'EditorControl.php'];
		yield 'the factory of a form' => ['EditorForms.php', ["'name'" => "'renamed'"], 'editor.latte'];
		yield 'the action adding a field to a form of a component' => [
			'EditorPresenter.php',
			["'added'" => "'moved'"],
			'EditorControl.php',
		];

		yield 'the class reading a form' => ['EditorReader.php', ["['name']" => "['unknown']"], 'EditorReader.php'];
		yield 'the line of an add in a method the class hands a component to' => [
			'EditorHanding.php',
			["\t\t\$container->addText('own');" => "\n\t\t\$container->addText('own');"],
			'EditorHanding.php',
		];

		yield 'the line of an add in a method of another class' => [
			'EditorFilling.php',
			["\t\t\$container->addText('filled');" => "\n\t\t\$container->addText('filled');"],
			'EditorFilling.php',
		];

		yield 'a script the findings name' => ['editor-script.php', ["'scripted'" => "'edited'"], 'editor-script.php'];
		yield 'a file the tips name' => [
			'EditorMailControl.php',
			["\t\t\$template->render();" => "\n\t\t\$template->render();"],
			'EditorMailControl.php',
		];

		yield 'a constant in the path of an include' => ['editor.latte', ["'one'" => "'two'"], 'kind-one.latte'];
		yield 'the type a block declares' => ['blocks.latte', ['varType int' => 'varType string'], 'blocks.latte'];
		yield 'the type of a variable a block reads' => ['blocks.latte', ["\$head = 'a'" => '$head = 1'], 'blocks.latte'];
	}

	/**
	 * @param array<string, string> $replacements
	 * @param string|null $reportedAt a file the edit brings a finding of
	 *
	 * @dataProvider provideEdits
	 */
	public function testAnUnsavedEditIsReportedAsTheSavedOneAndLeavesNothingBehind(
		string $file,
		array $replacements,
		?string $reportedAt
	): void
	{
		$scenario = $this->newScenario('editor');
		try {
			$this->seedEditor($scenario);
			$scenario->withTipsOf('orisai.nette.latte.templatePropertyUninitialized');
			$seeded = $scenario->settle()->getErrorText();
			self::assertStringContainsString('The script editor-script.php ', $seeded);
			self::assertStringContainsString('The template is created in EditorMailControl.php.', $seeded);
			$source = $scenario->getSourceDir() . '/' . $file;
			$saved = FileSystem::read($source);
			$edited = str_replace(array_keys($replacements), array_values($replacements), $saved);
			self::assertNotSame($saved, $edited);
			$copy = self::Copy . '/buffer-' . $file;

			$unchanged = $scenario->edited($file, $saved, $copy);
			self::assertSame($seeded, $unchanged->getErrorText(), 'a copy of the saved file changes nothing');

			$editor = $scenario->edited($file, $edited, $copy);
			self::assertSame($saved, FileSystem::read($source));
			self::assertStringNotContainsString(self::Copy, $editor->getErrorText());
			self::assertStringNotContainsString('buffer-', $editor->getErrorText());

			self::assertSame($seeded, $scenario->run()->getErrorText(), 'the run after, its result cache kept');
			self::assertSame($seeded, $scenario->cold()->getErrorText(), 'the run after, its stores alone kept');

			$scenario->write($file, $edited);
			$expected = $scenario->pristine()->getErrorText();
			self::assertSame($expected, $editor->getErrorText());
			if ($reportedAt !== null) {
				self::assertNotSame($seeded, $expected);
				self::assertStringContainsString($reportedAt . ':', $expected);
			}
		} finally {
			$scenario->cleanup();
		}
	}

	public function testAnUnsavedEditReanalysesNoMoreFilesThanTheSavedOne(): void
	{
		$scenario = $this->newScenario('editor-reanalysed');
		try {
			$this->seedEditor($scenario);
			$scenario->settle();
			$saved = FileSystem::read($scenario->getSourceDir() . '/EditorControl.php');
			$copy = self::Copy . '/EditorControl.php';
			self::assertSame(0, $scenario->edited('EditorControl.php', $saved, $copy)->getReanalysedFiles());

			$edited = str_replace("\t\t\$this->assignShared();\n", "\n\t\t\$this->assignShared();\n", $saved);
			$editor = $scenario->edited('EditorControl.php', $edited, $copy);
			$scenario->write('EditorControl.php', $edited);
			self::assertSame(['EditorControl.php'], $scenario->run()->getAnalysedFiles());
			self::assertSame(
				[$scenario->getScratchDir() . '/' . $copy],
				$editor->getAnalysedFiles(),
				'neither the templates nor the readers of its facts',
			);
		} finally {
			$scenario->cleanup();
		}
	}

	public function testTheNarrowingStoreIsNotWrittenFromACopyAndItsLagIsReported(): void
	{
		$store = TempDirectory::inProject('editor-narrowing');
		$this->setParameter('orisai.nette.latte.narrowing.storePath', $store);
		$scenario = $this->newScenario('editor-narrowing');
		try {
			$this->seed($scenario);
			$saved = "{include 'below.latte', x => strlen('a')}\n";
			$scenario->write('above.latte', $saved);
			$scenario->write('below.latte', "{\$x + 1}\n");
			$scenario->write('page.latte', "{layout 'frame.latte'}\n{var \$given = strlen('a')}\n");
			$scenario->write('frame.latte', "{\$given + 1}\n");
			$seeded = $scenario->settle()->getErrorText();
			$slices = self::slices($store);
			$copy = self::Copy . '/above.latte';
			self::assertStringNotContainsString(LatteSiteScopeWriterRule::IDENTIFIER, $seeded);
			self::assertSame($seeded, $scenario->edited('above.latte', $saved, $copy)->getErrorText());

			$edited = $scenario->edited('above.latte', "{include 'below.latte', x => strtoupper('a')}\n", $copy);
			self::assertStringContainsString(
				'The Latte narrowing store does not hold what 1 including template passes: '
				. $scenario->projectRelative('above.latte') . '.',
				$edited->getErrorText(),
			);
			self::assertStringNotContainsString(self::Copy, $edited->getErrorText());
			$declared = $scenario->edited(
				'frame.latte',
				"{varType int \$given}\n{\$given + 1}\n",
				self::Copy . '/frame.latte',
			);
			self::assertStringContainsString(LatteSiteScopeWriterRule::IDENTIFIER, $declared->getErrorText());
			self::assertSame($slices, self::slices($store));
			self::assertSame($seeded, $scenario->run()->getErrorText());
		} finally {
			$scenario->cleanup();
			FileSystem::delete($store);
		}
	}

	public function testACopyOfATemplateNotNamedAsOneIsRefused(): void
	{
		$scenario = $this->newScenario('editor-name');
		try {
			$this->seedEditor($scenario);
			$this->expectException(RuntimeException::class);
			$this->expectExceptionMessage('The temporary copy of a template must be named *.latte');
			$scenario->edited('part.latte', "{\$of}\n", 'editor/part.tmp');
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return array<string, string>
	 */
	private static function slices(string $store): array
	{
		$slices = [];
		$files = glob($store . '/*');
		foreach ($files === false ? [] : $files as $file) {
			$slices[$file] = FileSystem::read($file);
		}

		return $slices;
	}

	private function seedEditor(InvalidationScenario $scenario): void
	{
		$this->setParameter('checkUninitializedProperties', true);
		$this->seed($scenario);
		$scenario->write('EditorControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EditorControl extends \Nette\Application\UI\Control
{

	use EditorAssigns;

	private EditorForms $forms;

	private EditorTitles $titles;

	public function __construct(EditorForms $forms, EditorTitles $titles)
	{
		$this->forms = $forms;
		$this->titles = $titles;
	}

	public function render(): void
	{
		$this->template->title = 'title';
		$this->template->computed = $this->titles->title();
		$this->assignShared();
		$this->template->setFile(__DIR__ . '/editor.latte');
		$this->template->render();
	}

	public function requireAdded(): void
	{
		$this['form']['added']->setRequired();
	}

	protected function createComponentForm(): \Nette\Application\UI\Form
	{
		return $this->forms->create();
	}

}

PHP);
		$scenario->write('EditorPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EditorPresenter extends \Nette\Application\UI\Presenter
{

	private EditorForms $forms;

	private EditorTitles $titles;

	public function __construct(EditorForms $forms, EditorTitles $titles)
	{
		parent::__construct();
		$this->forms = $forms;
		$this->titles = $titles;
	}

	public function actionDefault(): void
	{
		$this['editor']['form']->addText('added', 'Added');
	}

	protected function createComponentEditor(): EditorControl
	{
		return new EditorControl($this->forms, $this->titles);
	}

}

PHP);
		$scenario->write('EditorAssigns.php', <<<'PHP'
<?php declare(strict_types = 1);

trait EditorAssigns
{

	private function assignShared(): void
	{
		$this->template->shared = 'shared';
	}

}

PHP);
		$scenario->write('EditorTitles.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EditorTitles
{

	public function title(): string
	{
		return 'title';
	}

}

PHP);
		$scenario->write('EditorForms.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EditorForms
{

	public function create(): \Nette\Application\UI\Form
	{
		$form = new \Nette\Application\UI\Form();
		$form->addText('name', 'Name');

		return $form;
	}

}

PHP);
		$scenario->write('EditorReader.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EditorReader
{

	public function read(EditorForms $forms): void
	{
		$form = $forms->create();
		$form['name']->setRequired();
	}

}

PHP);
		$scenario->write('editor.latte', <<<'LATTE'
{$title}
{$shared}
{$computed|upper}
{form form}{input name}{/form}
{include 'part.latte', of => 1}
{var $kind = 'one'}
{include "kind-$kind.latte"}
{include 'blocks.latte'}

LATTE);
		$scenario->write('kind-one.latte', "one\n");
		$scenario->write('kind-two.latte', "two\n");
		$scenario->write('blocks.latte', <<<'LATTE'
{var $head = 'a'}
{define row, $cell}
	{varType int $cell}
	{$cell + 1}
{/define}
{include row, 1}
{block reading}{$head|upper}{/block}

LATTE);
		$scenario->write('EditorHanding.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EditorHanding extends \Nette\Application\UI\Control
{

	public function handleOwn(string $name): void
	{
		$form = $this[$name];
		assert($form instanceof \Nette\Application\UI\Form);
		$this->own($form);
		EditorFilling::fill($form);
	}

	private function own(\Nette\Forms\Container $container): void
	{
		$container->addText('own');
	}

}

PHP);
		$scenario->write('EditorMailTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EditorMailTemplate extends \Nette\Bridges\ApplicationLatte\Template
{

	public string $subject;

}

PHP);
		$scenario->write('EditorMailControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EditorMailControl extends \Nette\Application\UI\Control
{

	private \Nette\Bridges\ApplicationLatte\TemplateFactory $factory;

	public function __construct(\Nette\Bridges\ApplicationLatte\TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	public function render(): void
	{
		$template = $this->factory->createTemplate($this, EditorMailTemplate::class);
		$template->setFile(__DIR__ . '/mail.latte');
		$template->render();
	}

}

PHP);
		$scenario->write('mail.latte', "mail\n");
		$scenario->write('editor-script.php', <<<'PHP'
<?php declare(strict_types = 1);

$control = new EditorControl(new EditorForms(), new EditorTitles());
$control['form']->addText('scripted');

PHP);
		$scenario->write('EditorFilling.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EditorFilling
{

	public static function fill(\Nette\Forms\Container $container): void
	{
		$container->addText('filled');
	}

}

PHP);
		$scenario->write('part.latte', "{\$of}\n");
	}

}
