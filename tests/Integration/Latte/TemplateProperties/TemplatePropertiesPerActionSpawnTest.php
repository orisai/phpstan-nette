<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\TemplateProperties;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function dirname;
use function implode;

// A presenter's template class is the one Presenter::formatTemplateClass() gives the action in effect where the template
// is created - `<Base><Action>Template` where it exists, else `<Base>Template` - and the view plays no part
// (TemplatePropertyJudge::actionClasses()): each action's template properties are judged against its own class where
// the action is the entry action wherever the template is created; a changeAction() or a template touched before
// Presenter::run() sets the action leaves the per-action classes to PHPStan, as before.
final class TemplatePropertiesPerActionSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/template-properties.neon';

	public function testEachActionIsJudgedAgainstItsOwnTemplateClass(): void
	{
		$scenario = self::scenario('template-properties-per-action');
		try {
			foreach (self::corpus() as $file => $contents) {
				$scenario->write($file, $contents);
			}

			$expected = [
				'CatalogPresenter.php:24 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' CatalogDetailTemplate::$price is not assigned on any render path of CatalogPresenter.',
				'InjectedDetailTemplate.php:9 :: property.uninitialized :: Class InjectedDetailTemplate has an'
					. ' uninitialized property $item. Give it default value or assign it in the constructor.',
				'InjectedPresenter.php:6 :: orisai.nette.latte.templatePropertiesNotFollowed :: Template properties of the'
					. ' per-action template classes of InjectedPresenter are not checked.',
				'InjectedTemplate.php:9 :: property.uninitialized :: Class InjectedTemplate has an uninitialized property'
					. ' $title. Give it default value or assign it in the constructor.',
				'SwitchEditTemplate.php:9 :: property.uninitialized :: Class SwitchEditTemplate has an uninitialized'
					. ' property $item. Give it default value or assign it in the constructor.',
				'SwitchPresenter.php:6 :: orisai.nette.latte.templatePropertiesNotFollowed :: Template properties of the'
					. ' per-action template classes of SwitchPresenter are not checked.',
				'ViewDetailTemplate.php:9 :: property.uninitialized :: Class ViewDetailTemplate has an uninitialized'
					. ' property $item. Give it default value or assign it in the constructor.',
			];

			$run = $scenario->settle();
			self::assertSame(implode("\n", $expected), $run->getErrorText());
			self::assertSame(0, $scenario->run()->getReanalysedFiles());
			self::assertSame($run->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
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
				// Each action assigns its own class's property; the detail action's class has one no path assigns.
				'CatalogPresenter' => <<<'PHP'
final class CatalogPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->template->title = 'Catalog';
	}

	public function actionDetail(): void
	{
		$this->prepare();
	}

	private function prepare(): void
	{
		$this->template->item = 'Item';
	}

	public function renderDetail(): void
	{
	}

}
PHP,
				'CatalogTemplate' => <<<'PHP'
final class CatalogTemplate extends Template
{

	public string $title;

}
PHP,
				'CatalogDetailTemplate' => <<<'PHP'
final class CatalogDetailTemplate extends Template
{

	public string $item;

	public int $price;

}
PHP,
				// setView() changes the view, not the class: the default action renders the detail view with ViewTemplate.
				'ViewPresenter' => <<<'PHP'
final class ViewPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->template->title = 'View';
		$this->setView('detail');
	}

}
PHP,
				'ViewTemplate' => <<<'PHP'
final class ViewTemplate extends Template
{

	public string $title;

}
PHP,
				'ViewDetailTemplate' => <<<'PHP'
final class ViewDetailTemplate extends Template
{

	public string $item;

}
PHP,
				// changeAction() makes the action at the template's creation depend on where it is created.
				'SwitchPresenter' => <<<'PHP'
final class SwitchPresenter extends Presenter
{

	public function actionDefault(): void
	{
		$this->changeAction('edit');
	}

	public function actionEdit(): void
	{
		$this->template->item = 'Edit';
	}

}
PHP,
				'SwitchEditTemplate' => <<<'PHP'
final class SwitchEditTemplate extends Template
{

	public string $item;

}
PHP,
				// An inject method runs before Presenter::run() sets the action: a template created there is <Base>Template.
				'InjectedPresenter' => <<<'PHP'
final class InjectedPresenter extends Presenter
{

	public function injectTitle(): void
	{
		$this->template->title = 'Injected';
	}

	public function actionDetail(): void
	{
		$this->template->item = 'Item';
	}

}
PHP,
				'InjectedTemplate' => <<<'PHP'
class InjectedTemplate extends Template
{

	public string $title;

}
PHP,
				'InjectedDetailTemplate' => <<<'PHP'
final class InjectedDetailTemplate extends InjectedTemplate
{

	public string $item;

}
PHP,
			] as $class => $body
		) {
			$corpus[$class . '.php'] = "<?php declare(strict_types = 1);\n\nuse Nette\\Application\\UI\\Presenter;\n"
				. "use Nette\\Bridges\\ApplicationLatte\\Template;\n\n" . $body . "\n";
		}

		foreach (['Catalog/default', 'Catalog/detail', 'View/default', 'View/detail', 'Switch/default', 'Switch/edit', 'Injected/detail'] as $view) {
			$corpus['templates/' . $view . '.latte'] = "ok\n";
		}

		return $corpus;
	}

}
