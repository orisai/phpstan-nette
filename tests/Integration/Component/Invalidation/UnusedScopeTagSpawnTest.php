<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Invalidation;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function dirname;
use function explode;
use function preg_match;
use function sort;
use function sprintf;

/**
 * The lines of `@orisai-nette-component-scope` no code of a closed project uses, whatever analyses the files and in
 * which order, and after an edit elsewhere removing or adding the last use.
 */
final class UnusedScopeTagSpawnTest extends BaseTestCase
{

	private const HEAD = "<?php declare(strict_types = 1);\n\nnamespace Scratch\\Scopes;\n\n"
		. "use Nette\\Application\\UI\\Control;\nuse Nette\\Application\\UI\\Form;\nuse Nette\\Application\\UI\\Presenter;\n"
		. "use Nette\\Forms\\Controls\\TextInput;\n\n";

	/**
	 * @return iterable<string, array{list<string>, string, list<string>}>
	 */
	public static function provideLines(): iterable
	{
		$write = "\$this['order']['form']->setDefaults([]);";

		yield 'used' => [['parent write form'], $write, []];
		yield 'not used' => [['parent handle form'], '', [self::whole('parent handle form')]];
		yield 'one action of two' => [
			['parent write|handle form'],
			$write,
			[self::part('parent write|handle form', 'handle', 'parent write form')],
		];

		yield 'one actor of two' => [
			['parent|subclass write form'],
			$write,
			[self::part('parent|subclass write form', 'subclass', 'parent write form')],
		];

		yield 'two actions of three' => [
			['parent write|change|read form'],
			$write,
			[self::part('parent write|change|read form', "change', 'read", 'parent write form')],
		];

		yield 'any and anyone are used by one action of one actor' => [['anyone any'], $write, []];
		yield 'any nothing uses' => [['anyone any'], '', [self::whole('anyone any')]];
		yield 'the read on the way uses nothing' => [
			['parent write form', 'parent read form'],
			$write,
			[self::whole('parent read form')],
		];

		yield 'a read into a variable is what is done with it' => [
			['parent write|read form'],
			"\$form = \$this['order']['form']; \$form->setDefaults([]);",
			[self::part('parent write|read form', 'read', 'parent write form')],
		];

		yield 'another path' => [
			['parent write form-note', 'parent write other'],
			"\$this['order']['form']['note']->setDefaultValue('x');",
			[self::whole('parent write other')],
		];

		yield 'a name chosen at runtime may be the one' => [
			['parent write form-note', 'parent read form'],
			"\$name = \$this->getName(); \$this['order']['form'][\$name]->setDefaultValue('x');",
			[self::whole('parent read form')],
		];

		yield 'an add of the name' => [
			['parent add form-added TextInput', 'parent add form-never TextInput'],
			"\$this['order']['form']->addText('added');",
			[self::whole('parent add form-never TextInput')],
		];

		yield 'an add of the name of another class' => [
			['parent add form-added \Nette\Forms\Controls\TextArea'],
			"\$this['order']['form']->addText('added');",
			[],
		];

		yield 'a class without its add' => [
			['parent add|write form-note TextInput'],
			"\$this['order']['form']['note']->setDefaultValue('x');",
			[self::part('parent add|write form-note TextInput', 'add', 'parent write form-note')],
		];

		yield 'handed to code that is not read' => [
			['parent add|remove|change|write form', 'parent change form-note', 'parent handle other'],
			"(\$this->filler)(\$this['order']['form']);",
			[self::whole('parent handle other')],
		];

		yield 'a helper doing two things, one not allowed' => [
			['parent change form'],
			"self::help(\$this['order']['form']);",
			[],
		];

		yield 'reported for the path, the class or another line' => [
			['parent write nowhere', 'parent add form-x Missing', 'parent write', 'parent write form'],
			$write,
			[],
		];
	}

	/**
	 * @testWith ["a", false]
	 *           ["z", false]
	 *           ["a", true]
	 */
	public function testWhatALineIsUsedBy(string $directory, bool $spawned): void
	{
		$scenario = self::scenario();
		if ($spawned) {
			$scenario->spawnWorkers();
		} else {
			$scenario->singleProcess();
		}

		$expected = [];
		$case = 0;
		try {
			foreach (self::provideLines() as [$lines, $code, $findings]) {
				$name = 'Order' . ++$case;
				$scenario->write(sprintf('%s/%sControl.php', $directory, $name), self::order($name, $lines));
				$scenario->write(sprintf('m/%sPresenter.php', $name), self::presenter($name, $code));
				foreach ($findings as $finding) {
					$expected[] = sprintf('%sControl.php: ', $name) . sprintf(
						$finding,
						'Scratch\Scopes\\' . $name . 'Control',
					);
				}
			}

			sort($expected);
			self::assertSame($expected, self::unused($scenario->run()));
		} finally {
			$scenario->cleanup();
		}
	}

	public function testALineOfABaseClassIsUsedThroughAnySubclassAndReportedOnce(): void
	{
		$scenario = self::scenario();
		$base = self::order(
			'Base',
			['parent write form', 'parent read form', 'subclass change form-note', 'subclass remove form'],
		);
		try {
			$scenario->write('BaseControl.php', $base);
			$scenario->write('SmallControl.php', self::HEAD . "class SmallControl extends BaseControl\n{\n}\n");
			$scenario->write('LargeControl.php', self::HEAD . "class LargeControl extends BaseControl\n{\n\n"
				. "\tpublic function lock(): void\n\t{\n\t\t\$this['form']['note']->setDisabled();\n\t}\n\n}\n");
			$scenario->write(
				'SmallPresenter.php',
				self::presenter('Small', "\$this['order']['form']->setDefaults([]);"),
			);
			$scenario->write('LargePresenter.php', self::presenter('Large', ''));
			$read = 'BaseControl.php: ' . sprintf(self::whole('parent read form'), 'Scratch\Scopes\BaseControl');
			$remove = 'BaseControl.php: ' . sprintf(self::whole('subclass remove form'), 'Scratch\Scopes\BaseControl');
			self::assertSame([$read, $remove], self::unused($scenario->run()));

			$scenario->write('LargeControl.php', self::HEAD . "class LargeControl extends BaseControl\n{\n\n"
				. "\tprotected function createComponentForm(): Form\n\t{\n\t\t\$form = new Form();\n"
				. "\t\t\$form->addText('other');\n\n\t\treturn \$form;\n\t}\n\n}\n");
			$change = 'BaseControl.php: ' . sprintf(
				self::whole('subclass change form-note'),
				'Scratch\Scopes\BaseControl',
			);
			self::assertSame([$read, $change], self::unused($scenario->run()));
		} finally {
			$scenario->cleanup();
		}
	}

	public function testAnEditElsewhereRemovingTheLastUseReportsTheLine(): void
	{
		$used = self::presenter('Order', "\$this['order']['form']->setDefaults([]);");
		$finding = ['OrderControl.php: ' . sprintf(self::whole('parent write form'), 'Scratch\Scopes\OrderControl')];
		$scenario = self::scenario();
		try {
			$scenario->write('OrderControl.php', self::order('Order', ['parent write form']));
			$scenario->write('OrderPresenter.php', $used);
			self::assertSame([], self::unused($scenario->settle()));

			$scenario->write('OrderPresenter.php', self::presenter('Order', ''));
			$edited = $scenario->run();
			self::assertSame(['OrderPresenter.php'], $edited->getAnalysedFiles());
			self::assertSame($finding, self::unused($edited));
			$warm = $scenario->run();
			self::assertSame([], $warm->getAnalysedFiles());
			self::assertSame($finding, self::unused($warm));
			self::assertSame($finding, self::unused($scenario->cold()));

			$scenario->write('OrderPresenter.php', $used);
			self::assertSame([], self::unused($scenario->run()));

			$scenario->write('OrderControl.php', self::order('Order', ['parent write|handle form']));
			self::assertSame(
				['OrderControl.php: ' . sprintf(
					self::part('parent write|handle form', 'handle', 'parent write form'),
					'Scratch\Scopes\OrderControl',
				)],
				self::unused($scenario->run()),
			);

			$scenario->delete('OrderPresenter.php');
			$scenario->write('OrderControl.php', self::order('Order', ['parent write form']));
			self::assertSame($finding, self::unused($scenario->run()));
		} finally {
			$scenario->cleanup();
		}
	}

	public function testARunOverAPartOfTheProjectReportsNothing(): void
	{
		$scenario = self::scenario();
		try {
			$scenario->write('part/OrderControl.php', self::order('Order', ['parent write form']));
			$scenario->write('rest/Other.php', self::HEAD . "final class Other\n{\n}\n");
			self::assertCount(1, self::unused($scenario->run()));
			$scenario->pathsOnTheCommandLine('part');
			self::assertSame([], self::unused($scenario->run()));
		} finally {
			$scenario->cleanup();
		}
	}

	public function testAUseInTestCodeCountsAlsoWhenTheTestsAreNotAnalysed(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'unused-scope-tags-tests',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/closed-project.neon',
				$paths,
				$tmpDir,
				['orisai.trace.testPaths' => [$paths[0] . '/tests']],
			)->getConfigPath(),
		);
		try {
			$scenario->write('src/OrderControl.php', self::order('Order', ['parent write form', 'parent handle form']));
			$scenario->write(
				'tests/OrderPresenter.php',
				self::presenter('Order', "\$this['order']['form']->setDefaults([]);"),
			);
			self::assertSame(
				['OrderControl.php: @orisai-nette-component-scope parent handle form is unused, no code does what it allows'
					. ' with Scratch\Scopes\OrderControl.'],
				self::unused($scenario->run()),
			);

			$scenario->pathsOnTheCommandLine('src');
			self::assertSame([], self::unused($scenario->run()));
		} finally {
			$scenario->cleanup();
		}
	}

	public function testALineOfAStubFileIsReportedThere(): void
	{
		$stub = TempDirectory::path('unused-scope-tags-stub') . '/Grid.stub';
		FileSystem::write(
			$stub,
			"<?php\n\nnamespace Scratch\\Grid;\n\n/**\n * @orisai-nette-component-scope parent write form\n"
				. " * @orisai-nette-component-scope parent read form\n */\nclass Grid\n{\n}\n",
		);
		$grid = TempDirectory::path('unused-scope-tags-package') . '/Grid.php';
		FileSystem::write(
			$grid,
			"<?php\n\nnamespace Scratch\\Grid;\n\nclass Grid extends \\Nette\\Application\\UI\\Control\n{\n\n"
				. "\tprotected function createComponentForm(): \\Nette\\Application\\UI\\Form\n\t{\n"
				. "\t\treturn new \\Nette\\Application\\UI\\Form();\n\t}\n\n}\n",
		);
		$scenario = self::scenario(['stubFiles' => [$stub], 'scanFiles' => [$grid], 'bootstrapFiles' => [$grid]]);
		try {
			$scenario->write('GridPresenter.php', self::HEAD . "final class GridPresenter extends Presenter\n{\n\n"
				. "\tpublic function actionDefault(): void\n\t{\n\t\t\$this['grid']['form']->setDefaults([]);\n\t}\n\n"
				. "\tprotected function createComponentGrid(): \\Scratch\\Grid\\Grid\n\t{\n"
				. "\t\treturn new \\Scratch\\Grid\\Grid();\n\t}\n\n}\n");
			self::assertSame(
				['Grid.stub: ' . sprintf(self::whole('parent read form'), 'Scratch\Grid\Grid')],
				self::unused($scenario->run()),
			);
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @testWith ["open", false, false]
	 *           ["closed", false, true]
	 *           ["closed", true, true]
	 */
	public function testOnlyAClosedProjectReportsWhateverOfTheOutsideIsTraced(
		string $projectType,
		bool $traced,
		bool $reported
	): void
	{
		$scenario = self::scenario([
			'projectType' => $projectType,
			'orisai.nette.component.scopes.traceOutside' => $traced,
		]);
		try {
			$scenario->write('OrderControl.php', self::order('Order', ['parent write form', 'parent add form-x']));
			$scenario->write('OrderPresenter.php', self::presenter('Order', "\$this['order']['form']->addText('x');"));
			self::assertSame(
				$reported
					? ['OrderControl.php: ' . sprintf(self::whole('parent write form'), 'Scratch\Scopes\OrderControl')]
					: [],
				self::unused($scenario->run()),
			);
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @param list<string> $lines
	 */
	private static function order(string $name, array $lines): string
	{
		$tags = '';
		foreach ($lines as $line) {
			$tags .= ' * @orisai-nette-component-scope ' . $line . "\n";
		}

		return self::HEAD . "/**\n" . $tags . " */\nclass " . $name . "Control extends Control\n{\n\n"
			. "\tprotected function createComponentForm(): Form\n\t{\n\t\t\$form = new Form();\n"
			. "\t\t\$form->addText('note');\n\n\t\treturn \$form;\n\t}\n\n"
			. "\tprotected function createComponentOther(): Form\n\t{\n\t\treturn new Form();\n\t}\n\n}\n";
	}

	private static function presenter(string $name, string $code): string
	{
		return self::HEAD . 'final class ' . $name . "Presenter extends Presenter\n{\n\n"
			. "\t/** @var callable(Form): void */\n\tpublic \$filler;\n\n"
			. "\tpublic function actionDefault(): void\n\t{\n\t\t" . $code . "\n\t}\n\n"
			. "\tprotected function createComponentOrder(): " . $name . "Control\n\t{\n\t\treturn new " . $name
			. "Control();\n\t}\n\n"
			. "\tpublic static function help(Form \$form): void\n\t{\n\t\t\$form->setDefaults([]);\n"
			. "\t\t\$form['note']->setDisabled();\n\t\t\$form->addText('more');\n\t}\n\n}\n";
	}

	private static function whole(string $line): string
	{
		return '@orisai-nette-component-scope ' . $line . ' is unused, no code does what it allows with %s.'
			. ' | Remove the line.';
	}

	private static function part(string $line, string $unused, string $left): string
	{
		return '@orisai-nette-component-scope ' . $line . ": '" . $unused . "' is unused, no code does what it allows with %s."
			. ' | Write @orisai-nette-component-scope ' . $left . '.';
	}

	/**
	 * @return list<string> each with the name of its file
	 */
	private static function unused(AnalysisRun $run): array
	{
		$found = [];
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if (preg_match('~([^/:]+):\d+ :: orisai\.nette\.component\.unusedTag :: (.+)$~', $line, $match) === 1) {
				$found[] = $match[1] . ': ' . $match[2];
			}
		}

		sort($found);

		return $found;
	}

	/**
	 * @param array<string, bool|string|list<string>> $parameters
	 */
	private static function scenario(array $parameters = []): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			'unused-scope-tags',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				__DIR__ . '/closed-project.neon',
				$paths,
				$tmpDir,
				$parameters + ['orisai.trace.testPaths' => []],
			)->getConfigPath(),
		)->withTipsOf('orisai.nette.component.unusedTag');
	}

}
