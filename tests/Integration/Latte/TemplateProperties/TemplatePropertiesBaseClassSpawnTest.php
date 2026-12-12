<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\TemplateProperties;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function file_get_contents;
use function implode;
use function unserialize;

// A property a base template class declares is judged for each concrete template class extending it, by the renderers
// creating that class, and PHPStan's report on the base class is replaced exactly when every concrete subclass is
// answered (TemplatePropertyJudge): one control rendered outside a presenter is reported at its own render, a concrete
// subclass nothing judges keeps PHPStan's report on its base. Filtering a presenter's children by class
// (`getComponents(false, X::class)`) creates no control.
final class TemplatePropertiesBaseClassSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/template-properties.neon';

	public function testABaseClassPropertyIsJudgedPerConcreteClass(): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'template-properties-base-class',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
					'projectType' => 'closed',
					'fileExtensions' => ['php', 'latte'],
				],
			)->getConfigPath(),
		);
		try {
			foreach (self::corpus() as $file => $contents) {
				$scenario->write($file, $contents);
			}

			$expected = [];
			if (InstalledVersionsGuard::satisfies('nette/component-model', '^4.0')) {
				$expected[] = 'HostPresenter.php:23 :: orisai.nette.component.getComponentsArguments :: Call to'
					. ' Nette\ComponentModel\Container::getComponents() with a filter type throws.';
			}

			$expected = [
				...$expected,
				'LegacyRunner.php:13 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' LooseTemplate::$presenter is not assigned in this render of LooseControl: the object rendered here is'
					. ' not attached to a presenter.',
				'LooseControl.php:21 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
					. ' LooseTemplate::$presenter might not be assigned: render path LooseControl::render() does not always'
					. ' assign it.',
				'PartialBaseTemplate.php:10 :: property.uninitialized :: Class PartialBaseTemplate has an uninitialized'
					. ' property $presenter. Give it default value or assign it in the constructor.',
			];

			$run = $scenario->settle();
			self::assertSame(implode("\n", $expected), $run->getErrorText());
			$stored = unserialize(
				(string) file_get_contents($scenario->getTmpDir() . '/discovery/template-properties.ser'),
				['allowed_classes' => false],
			);
			self::assertIsArray($stored);
			self::assertSame(
				[
					'BaseTemplate' => ['control' => 'initialised', 'presenter' => 'reported'],
					'PartialBaseTemplate' => [],
				],
				['BaseTemplate' => $stored['answers']['classes']['BaseTemplate'] ?? [], 'PartialBaseTemplate' => $stored['answers']['classes']['PartialBaseTemplate'] ?? []],
			);
			self::assertSame(
				'LegacyRunner.php:13 renders LooseControl outside a presenter, where the template factory assigns no $presenter.',
				$stored['answers']['findings']['LooseControl'][0]['tip'] ?? null,
			);
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
			self::assertSame($run->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return array<string, string>
	 */
	private static function corpus(): array
	{
		$corpus = [];
		foreach (
			[
				'GenericBaseControl' => <<<'PHP'
/**
 * @template T of Nette\Application\UI\Template
 * @property-read T $template
 */
abstract class GenericBaseControl extends Control
{

	/**
	 * @return class-string<T>
	 */
	abstract protected function getTemplateClass(): string;

	/**
	 * @return class-string<T>
	 */
	final public function formatTemplateClass(): string
	{
		return $this->getTemplateClass();
	}

}
PHP,
				'BaseTemplate' => <<<'PHP'
abstract class BaseTemplate extends Template
{

	public Presenter $presenter;

	public Control $control;

	final public function __construct(Latte\Engine $latte)
	{
		parent::__construct($latte);
	}

}
PHP,
				'WindowControl' => <<<'PHP'
/**
 * @extends GenericBaseControl<WindowTemplate>
 */
final class WindowControl extends GenericBaseControl
{

	public bool $restored = false;

	protected function getTemplateClass(): string
	{
		return WindowTemplate::class;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/window.latte');
		$this->template->render();
	}

}
PHP,
				'WindowTemplate' => <<<'PHP'
final class WindowTemplate extends BaseTemplate
{

}
PHP,
				'WindowControlFactory' => <<<'PHP'
interface WindowControlFactory
{

	public function create(): WindowControl;

}
PHP,
				'BellControl' => <<<'PHP'
/**
 * @extends GenericBaseControl<BellTemplate>
 */
final class BellControl extends GenericBaseControl
{

	protected function getTemplateClass(): string
	{
		return BellTemplate::class;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/bell.latte');
		$this->template->render();
	}

}
PHP,
				'BellTemplate' => <<<'PHP'
final class BellTemplate extends BaseTemplate
{

}
PHP,
				'LooseControl' => <<<'PHP'
/**
 * @extends GenericBaseControl<LooseTemplate>
 */
final class LooseControl extends GenericBaseControl
{

	protected function getTemplateClass(): string
	{
		return LooseTemplate::class;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/loose.latte');
		$this->template->render();
	}

}
PHP,
				'LooseTemplate' => <<<'PHP'
final class LooseTemplate extends BaseTemplate
{

}
PHP,
				'LegacyRunner' => <<<'PHP'
final class LegacyRunner
{

	public function run(): void
	{
		$control = new LooseControl();
		$control->render();
	}

}
PHP,
				'HostPresenter' => <<<'PHP'
final class HostPresenter extends Presenter
{

	private WindowControlFactory $windowFactory;

	public function __construct(WindowControlFactory $windowFactory)
	{
		parent::__construct();
		$this->windowFactory = $windowFactory;
	}

	/**
	 * @param mixed ...$args
	 */
	public function canonicalize(?string $destination = null, ...$args): void
	{
		foreach ($this->getComponents(false, WindowControl::class) as $window) {
			if ($window->restored) {
				$this->restore($window);
			}
		}

		parent::canonicalize($destination, ...$args);
	}

	private function restore(WindowControl $window): void
	{
		$window->restored = false;
	}

	protected function createComponentWindow(): WindowControl
	{
		return $this->windowFactory->create();
	}

	protected function createComponentBell(): BellControl
	{
		return new BellControl();
	}

	protected function createComponentLoose(): LooseControl
	{
		return new LooseControl();
	}

	protected function createComponentPartial(): PartialControl
	{
		return new PartialControl();
	}

}
PHP,
				'PartialBaseTemplate' => <<<'PHP'
abstract class PartialBaseTemplate extends Template
{

	public Presenter $presenter;

}
PHP,
				'PartialControl' => <<<'PHP'
/**
 * @extends GenericBaseControl<PartialTemplate>
 */
final class PartialControl extends GenericBaseControl
{

	protected function getTemplateClass(): string
	{
		return PartialTemplate::class;
	}

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/partial.latte');
		$this->template->render();
	}

}
PHP,
				'PartialTemplate' => <<<'PHP'
final class PartialTemplate extends PartialBaseTemplate
{

}
PHP,
				'StrayTemplate' => <<<'PHP'
final class StrayTemplate extends PartialBaseTemplate
{

}
PHP,
				'StrayMaker' => <<<'PHP'
final class StrayMaker
{

	public function make(Latte\Engine $latte): string
	{
		return (new StrayTemplate($latte))->renderToString(__DIR__ . '/partial.latte');
	}

}
PHP,
			] as $class => $body
		) {
			$corpus[$class . '.php'] = self::php($body);
		}

		$corpus['templates/Host/default.latte'] = "ok\n";
		foreach (['window', 'bell', 'loose', 'partial'] as $template) {
			$corpus[$template . '.latte'] = "ok\n";
		}

		return $corpus;
	}

	private static function php(string $body): string
	{
		return "<?php declare(strict_types = 1);\n\n"
			. "use Nette\\Application\\UI\\Control;\nuse Nette\\Application\\UI\\Presenter;\n"
			. "use Nette\\Bridges\\ApplicationLatte\\Template;\n\n" . $body . "\n";
	}

}
