<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use function strpos;

/**
 * A class a renderer's declarations name its template by stops and starts being a template, by its parent.
 */
final class TemplateAncestryInvalidationTest extends LatteInvalidationMatrixCase
{

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function dataRenderers(): iterable
	{
		yield 'a control' => [
			<<<'PHP'
abstract class BaseWidget extends \Nette\Application\UI\Control
{

	/** @return PageTemplate */
	protected function createTemplate(?string $class = null): \Nette\Application\UI\Template
	{
		return Made::$template;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/page.latte');
		$template->render();
	}

}
PHP,
			'variable.undefined',
		];

		yield 'a class that is no control' => [
			<<<'PHP'
abstract class BaseWidget
{

	/** @var PageTemplate */
	public $template;

	public function render(): void
	{
		$this->template->setFile(__DIR__ . '/page.latte');
		$this->template->render();
	}

}
PHP,
			'orisai.nette.latte.orphanTemplate',
		];
	}

	/**
	 * @dataProvider dataRenderers
	 */
	public function testTheParentOfTheTemplateClassChanges(string $base, string $finding): void
	{
		$scenario = $this->newScenario('template-ancestry');
		try {
			$this->seed($scenario);
			$scenario->write('BaseWidget.php', "<?php declare(strict_types = 1);\n\n" . $base . "\n");
			$scenario->write(
				'Widget.php',
				"<?php declare(strict_types = 1);\n\nfinal class Widget extends BaseWidget\n{\n}\n",
			);
			$scenario->write('Made.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Made
{

	/** @var mixed */
	public static $template;

}

PHP);
			$scenario->write('Page.php', $this->templateSource('Page'));
			$scenario->write(
				'PageTemplate.php',
				$this->templateSource('PageTemplate', 'Page', "\tpublic string \$title = '';\n"),
			);
			$scenario->write('page.latte', "{\$title}\n");
			DiscoveryStore::bootstrap(
				$this->discoveryStorePath($scenario->getSourceDir()),
				[$scenario->projectRelative('shared.latte'), $scenario->projectRelative('page.latte')],
			);

			$template = $scenario->settle()->getErrorText();
			self::assertFalse(strpos($template, 'page.latte:1'), $template);

			$scenario->write('Page.php', $this->templateSource('Page', '\stdClass'));
			$none = $scenario->settle()->getErrorText();
			self::assertNotFalse(strpos($none, 'page.latte:1 :: ' . $finding), $none);
			self::assertSame($scenario->pristine()->getErrorText(), $none);

			$scenario->settle();
			$scenario->write('Page.php', $this->templateSource('Page'));
			self::assertSame($template, $scenario->settle()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

}
