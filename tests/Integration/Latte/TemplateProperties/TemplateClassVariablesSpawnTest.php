<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\TemplateProperties;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function implode;

// A template paired with a typed template class has every public property of the class as a variable with the
// property's type, as {templateType} gives it, the template factory's ($presenter, $control) included, whether or not
// the render path assigns it: the class is a contract the template trusts, and whether it is fulfilled is the template
// properties' finding at the render call (a control rendered outside a presenter: $presenter). A property assigned in
// render() before $this->template->render($file), before setFile() and render(), and one no path assigns, on a control
// a presenter creates and on one rendered standalone; a variable that is no property and nothing assigns stays undefined. The class is read through PHPStan's
// reflection, so one PHP cannot load during the analysis is read too, with the set of variables a render has (static,
// trait and inherited properties, no @property tag) and the types PHPStan resolves (a class-local alias, a PHPDoc-only
// type); an unknown {templateType} class stays reported.
final class TemplateClassVariablesSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/template-properties.neon';

	private const HEAD = "<?php declare(strict_types = 1);\n\nuse Nette\\Application\\UI\\Control;\n"
		. "use Nette\\Application\\UI\\Presenter;\nuse Nette\\Bridges\\ApplicationLatte\\Template;\n\n";

	public function testTheDeclaredPropertiesOfThePairedTemplateClassAreVariables(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'template-class-variables',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
					'projectType' => 'closed',
					'fileExtensions' => ['php', 'latte'],
					'bootstrapFiles' => [dirname(__DIR__, 4) . '/tests/autoload.php', $paths[0] . '/autoload.php'],
					'excludePaths' => [$paths[0] . '/autoload.php'],
				],
			)->getConfigPath(),
		);
		try {
			$scenario->write('autoload.php', self::autoload());
			foreach (self::corpus() as $file => $contents) {
				$scenario->write($file, $contents);
			}

			$expected = [
				'DirectControl.php:16 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' DirectTemplate::$subtitle is not assigned on any render path of DirectControl.',
				'FileControl.php:17 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' FileTemplate::$subtitle is not assigned on any render path of FileControl.',
				'Runner.php:12 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' StandaloneTemplate::$presenter is not assigned in this render of StandaloneControl: the object rendered'
					. ' here is not attached to a presenter.',
				'StandaloneControl.php:16 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
					. ' StandaloneTemplate::$presenter might not be assigned: render path StandaloneControl::render() does not'
					. ' always assign it.',
				'StandaloneControl.php:16 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' StandaloneTemplate::$subtitle is not assigned on any render path of StandaloneControl.',
				'UnloadableControl.php:16 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' UnloadableTemplate::$subtitle is not assigned on any render path of UnloadableControl.',
				'direct.latte:4 :: variable.undefined :: Undefined variable: $nope',
				'direct.latte:5 :: property.nonObject :: Cannot access property $size on string.',
				'file.latte:4 :: variable.undefined :: Undefined variable: $nope',
				'standalone.latte:4 :: variable.undefined :: Undefined variable: $nope',
				'typed.latte:3 :: variable.undefined :: Undefined variable: $nope',
				'unknown.latte:1 :: orisai.nette.latte.unknownType :: Unknown template type class NoSuchTemplate.',
				'unknown.latte:2 :: variable.undefined :: Undefined variable: $heading',
				'unloadable-typed.latte:2 :: variable.undefined :: Undefined variable: $virtual',
				'unloadable.latte:2 :: variable.undefined :: Undefined variable: $nope',
				"unloadable.latte:3 :: offsetAccess.notFound :: Offset 'nope' does not exist on array{title: string}.",
				'unloadable.latte:5 :: variable.undefined :: Undefined variable: $virtual',
			];

			$run = $scenario->settle();
			self::assertSame(implode("\n", $expected), $run->getErrorText());
			self::assertSame($run->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	private static function autoload(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (strncmp($class, 'Unloadable', 10) !== 0 && is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP;
	}

	/**
	 * @return array<string, string>
	 */
	private static function corpus(): array
	{
		$corpus = [];
		foreach (
			[
				'DirectControl' => <<<'PHP'
/**
 * @property-read DirectTemplate $template
 */
final class DirectControl extends Control
{

	public function render(): void
	{
		$this->template->heading = 'Rows';
		$this->template->render(__DIR__ . '/direct.latte');
	}

}
PHP,
				'FileControl' => <<<'PHP'
/**
 * @property-read FileTemplate $template
 */
final class FileControl extends Control
{

	public function render(): void
	{
		$this->template->heading = 'Rows';
		$this->template->setFile(__DIR__ . '/file.latte');
		$this->template->render();
	}

}
PHP,
				'StandaloneControl' => <<<'PHP'
/**
 * @property-read StandaloneTemplate $template
 */
final class StandaloneControl extends Control
{

	public function render(): void
	{
		$this->template->heading = 'Rows';
		$this->template->render(__DIR__ . '/standalone.latte');
	}

}
PHP,
				'UnloadableControl' => <<<'PHP'
/**
 * @property-read UnloadableTemplate $template
 */
final class UnloadableControl extends Control
{

	public function render(): void
	{
		$this->template->heading = 'Rows';
		$this->template->render(__DIR__ . '/unloadable.latte');
	}

}
PHP,
				'HostPresenter' => <<<'PHP'
final class HostPresenter extends Presenter
{

	protected function createComponentDirect(): DirectControl
	{
		return new DirectControl();
	}

	protected function createComponentFile(): FileControl
	{
		return new FileControl();
	}

	protected function createComponentUnloadable(): UnloadableControl
	{
		return new UnloadableControl();
	}

}
PHP,
				'Runner' => <<<'PHP'
final class Runner
{

	public function run(): void
	{
		(new StandaloneControl())->render();
	}

}
PHP,
			] as $class => $body
		) {
			$corpus[$class . '.php'] = self::HEAD . $body . "\n";
		}

		$corpus['UnloadableTemplate.php'] = self::HEAD . <<<'PHP'
/**
 * @phpstan-type Rows list<array{title: string}>
 * @property string $virtual
 */
final class UnloadableTemplate extends Template
{

	use UnloadableExtras;

	public string $heading;

	public ?int $subtitle;

	public Presenter $presenter;

	public Control $control;

	/** @var Rows */
	public array $rows = [];

	/** @var non-empty-string */
	public $docOnly = 'x';

	public static int $counter = 0;

}

PHP;
		$corpus['UnloadableExtras.php'] = self::HEAD . "trait UnloadableExtras\n{\n\n\tpublic bool \$fromTrait = false;\n\n}\n";

		foreach (['Direct', 'File', 'Standalone'] as $prefix) {
			$corpus[$prefix . 'Template.php'] = self::HEAD . <<<PHP
final class {$prefix}Template extends Template
{

	public string \$heading;

	public ?int \$subtitle;

	public Presenter \$presenter;

	public Control \$control;

}

PHP;
		}

		foreach (['direct', 'file', 'standalone'] as $name) {
			$corpus[$name . '.latte'] = "<h1>{\$heading}</h1>\n{if \$subtitle !== null}{\$subtitle}{/if}\n"
				. "{\$heading|upper}\n{\$nope}\n";
		}

		$corpus['direct.latte'] .= "{\$heading->size}\n";
		foreach (['direct', 'file', 'standalone'] as $name) {
			$corpus[$name . '.latte'] .= "{\$presenter->getName()}{\$control->getName()}\n";
		}

		$corpus['unloadable.latte'] = "{\$heading}\n{\$nope}\n{\$rows[0]['title']|upper}{\$rows[0]['nope']}\n"
			. "{\$docOnly|upper}{\$counter}{\$fromTrait}\n{\$virtual}\n";
		$corpus['unloadable-typed.latte'] = "{templateType UnloadableTemplate}\n{\$rows[0]['title']}{\$fromTrait}{\$virtual}\n";
		$corpus['unknown.latte'] = "{templateType NoSuchTemplate}\n{\$heading}\n";
		$corpus['typed.latte'] = "{templateType StandaloneTemplate}\n{\$presenter->getName()}{\$control->getName()}{\$heading}\n"
			. "{\$nope}\n";

		return $corpus;
	}

}
