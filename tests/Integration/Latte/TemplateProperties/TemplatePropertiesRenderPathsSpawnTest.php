<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\TemplateProperties;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function file_get_contents;
use function implode;
use function unserialize;

/**
 * How the findings of several render paths of one template property are reported: at one place, with the other
 * paths and renderers in the tip.
 */
final class TemplatePropertiesRenderPathsSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/template-properties.neon';

	public function testFindingsOfSeveralRenderPaths(): void
	{
		$scenario = self::scenario('template-properties-render-paths');
		try {
			foreach (self::corpus() as $file => $contents) {
				$scenario->write($file, $contents);
			}

			$run = $scenario->settle();
			$tips = [];
			foreach (self::storedFindings($scenario) as $renderer => $findings) {
				foreach ($findings as $finding) {
					$tips[] = $renderer . '::$' . $finding['property'] . ' ' . (string) $finding['tip'];
				}
			}

			self::assertSame(
				implode("\n", [
					'ModesControl.php:29 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
						. ' ModesTemplate::$title might not be assigned: render path ModesControl::renderNarrow() does not'
						. ' always assign it.',
					'NamedControl.php:18 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template property'
						. ' NamedTemplate::$heading might not be assigned: render path NamedControl::render() does not always'
						. ' assign it.',
					'PanelBaseControl.php:15 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
						. ' PanelTemplate::$heading is not assigned on any render path of FirstPanelControl.',
					'SharedViewPresenter.php:15 :: orisai.nette.latte.templatePropertyPossiblyUninitialized :: Template'
						. ' property SharedViewTemplate::$title might not be assigned: render path action \'default\' of'
						. ' SharedViewPresenter does not always assign it.',
				]),
				$run->getErrorText(),
			);
			self::assertSame(
				[
					'ModesControl::$title It is assigned conditionally in ModesControl::draw().',
					'NamedControl::$heading NamedControl::render() assigns template variables the trace cannot name.',
					'PanelBaseControl::$heading This render does not get it from SecondPanelControl either.',
					'SharedViewPresenter::$title It is assigned conditionally in SharedViewPresenter::renderDefault().',
				],
				$tips,
			);
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return array<string, list<array{property: string, tip: string|null}>>
	 */
	private static function storedFindings(InvalidationScenario $scenario): array
	{
		$stored = unserialize(
			(string) file_get_contents($scenario->getTmpDir() . '/discovery/template-properties.ser'),
			['allowed_classes' => false],
		);
		self::assertIsArray($stored);

		/** @var array<string, list<array{property: string, tip: string|null}>> $findings */
		$findings = $stored['answers']['findings'];

		return $findings;
	}

	private static function scenario(string $name): InvalidationScenario
	{
		return InvalidationScenario::create(
			dirname(__DIR__, 4),
			$name,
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
	}

	/**
	 * @return array<string, string>
	 */
	private static function corpus(): array
	{
		$corpus = [];
		foreach (
			[
				'SharedViewPresenter' => <<<'PHP'
final class SharedViewPresenter extends Presenter
{

	public function actionOther(): void
	{
		$this->setView('default');
	}

	public function renderDefault(int $id): void
	{
		if ($id > 0) {
			$this->template->title = 'Shared';
		}
	}

}
PHP,
				'SharedViewTemplate' => <<<'PHP'
final class SharedViewTemplate extends Template
{

	public string $title;

}
PHP,
				'PanelBaseControl' => <<<'PHP'
/**
 * @property-read PanelTemplate $template
 */
abstract class PanelBaseControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/panel.latte');
	}

}
PHP,
				'FirstPanelControl' => <<<'PHP'
final class FirstPanelControl extends PanelBaseControl
{

}
PHP,
				'SecondPanelControl' => <<<'PHP'
final class SecondPanelControl extends PanelBaseControl
{

}
PHP,
				'PanelTemplate' => <<<'PHP'
final class PanelTemplate extends Template
{

	public string $heading;

	/** @var array<object> */
	public array $flashes;

}
PHP,
				'NamedControl' => <<<'PHP'
/**
 * @property-read NamedTemplate $template
 */
final class NamedControl extends Control
{

	public string $name = 'heading';

	public function render(): void
	{
		$this->template->{$this->name} = 'Named';
		$this->template->render(__DIR__ . '/named.latte');
	}

}
PHP,
				'NamedTemplate' => <<<'PHP'
final class NamedTemplate extends Template
{

	public string $heading;

}
PHP,
				'ModesControl' => <<<'PHP'
/**
 * @property-read ModesTemplate $template
 */
final class ModesControl extends Control
{

	public function renderWide(bool $titled): void
	{
		$this->draw($titled);
	}

	public function renderNarrow(bool $titled): void
	{
		$this->draw($titled);
	}

	private function draw(bool $titled): void
	{
		if ($titled) {
			$this->template->title = 'Modes';
		}

		$this->template->render(__DIR__ . '/modes.latte');
	}

}
PHP,
				'ModesTemplate' => <<<'PHP'
final class ModesTemplate extends Template
{

	public string $title;

}
PHP,
			] as $class => $body
		) {
			$corpus[$class . '.php'] = "<?php declare(strict_types = 1);\n\nuse Nette\\Application\\UI\\Control;\n"
				. "use Nette\\Application\\UI\\Presenter;\nuse Nette\\Bridges\\ApplicationLatte\\Template;\n\n" . $body . "\n";
		}

		foreach (['SharedView/default', 'SharedView/other'] as $view) {
			$corpus['templates/' . $view . '.latte'] = "ok\n";
		}

		foreach (['panel', 'named', 'modes'] as $template) {
			$corpus[$template . '.latte'] = "ok\n";
		}

		return $corpus;
	}

}
