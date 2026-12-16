<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function dirname;
use function strpos;

/**
 * A scanned subclass overriding a helper the constructor or a factory calls on `$this` may take a child away; one
 * overriding an unrelated helper, keeping the parent's adds, or declaring the name of a private helper may not.
 */
final class SubclassHelperOverrideSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('subclass-helper-override');
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$this->project->write('src/Menu.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Menu extends Nette\Application\UI\Control
{

}

PHP);
		$this->project->write(
			'src/Layout.php',
			self::base(
				'Layout',
				'protected function configure(): void',
				'protected function tune(Nette\Application\UI\Form $form): void',
			),
		);
		$this->project->write('src/BareLayout.php', <<<'PHP'
<?php declare(strict_types = 1);

final class BareLayout extends Layout
{

	protected function configure(): void
	{
		$this->removeComponent($this['menu']);
	}

	protected function tune(Nette\Application\UI\Form $form): void
	{
		unset($form['x']);
	}

}

PHP);
		$this->project->write(
			'src/Page.php',
			self::base(
				'Page',
				'protected function configure(): void',
				'protected function tune(Nette\Application\UI\Form $form): void',
			),
		);
		$this->project->write('src/BlogPage.php', <<<'PHP'
<?php declare(strict_types = 1);

final class BlogPage extends Page
{

	protected function configure(): void
	{
		parent::configure();
		$this->addComponent(new Menu(), 'sidebar');
	}

	protected function tune(Nette\Application\UI\Form $form): void
	{
		parent::tune($form);
		$form->addText('y');
	}

	public function describe(): void
	{
		$this->removeComponent($this['menu']);
	}

}

PHP);
		$this->project->write(
			'src/Panel.php',
			self::base(
				'Panel',
				'private function configure(): void',
				'final protected function tune(Nette\Application\UI\Form $form): void',
			),
		);
		$this->project->write('src/WidePanel.php', <<<'PHP'
<?php declare(strict_types = 1);

final class WidePanel extends Panel
{

	public function configure(): void
	{
		$this->removeComponent($this['menu']);
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testOnlyAnOverrideOfACalledHelperMayTakeAChildAway(): void
	{
		$expected = [
			'Layout.php:31 Dumped type: Menu|null',
			'Layout.php:32 Dumped type: Nette\Forms\Controls\TextInput|null',
			'Page.php:31 Dumped type: Menu',
			'Page.php:32 Dumped type: Nette\Forms\Controls\TextInput',
			'Panel.php:31 Dumped type: Menu',
			'Panel.php:32 Dumped type: Nette\Forms\Controls\TextInput',
		];

		self::assertSame($expected, $this->findings('closed'));
		self::assertSame($expected, $this->findings('open'));
	}

	private static function base(string $class, string $configure, string $tune): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

class $class extends Nette\Application\UI\Control
{

	public function __construct()
	{
		\$this->addComponent(new Menu(), 'menu');
		\$this->configure();
	}

	$configure
	{
	}

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		\$form = new Nette\Application\UI\Form();
		\$form->addText('x');
		\$this->tune(\$form);

		return \$form;
	}

	$tune
	{
	}

	public function read(): void
	{
		\PHPStan\dumpType(\$this->getComponent('menu', false));
		\PHPStan\dumpType(\$this['form']->getComponent('x', false));
	}

}

PHP;
	}

	/**
	 * @return list<string>
	 */
	private function findings(string $type): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'bootstrapFiles' => [
					dirname(__DIR__, 3) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'projectType' => $type,
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos((string) $message['message'], 'Dumped type') !== 0) {
				continue;
			}

			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['message'];
		}

		return $findings;
	}

}
