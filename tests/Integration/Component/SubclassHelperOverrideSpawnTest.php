<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function basename;
use function dirname;
use function strpos;

/**
 * A scanned subclass overriding a helper the constructor or a factory calls on `$this` or `static::`, or one of a class
 * calling more helpers than the walk follows, may take a child away; one overriding an unrelated helper, keeping the
 * parent's adds, or declaring the name of a private helper may not.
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
		$this->project->write('src/Shelf.php', <<<'PHP'
<?php declare(strict_types = 1);

class Shelf extends Nette\Application\UI\Control
{

	public function __construct()
	{
		$this->addComponent(new Menu(), 'menu');
		static::prepare();
	}

	protected function prepare(): void
	{
		$this->step1();
		$this->step2();
		$this->step3();
		$this->step4();
		$this->step5();
		$this->step6();
		$this->step7();
		$this->step8();
		$this->step9();
		$this->step10();
		$this->step11();
		$this->step12();
		$this->step13();
		$this->step14();
		$this->step15();
		$this->step16();
		$this->step17();
		$this->step18();
		$this->step19();
		$this->step20();
		$this->step21();
		$this->step22();
		$this->step23();
		$this->step24();
		$this->step25();
		$this->step26();
		$this->step27();
		$this->step28();
		$this->step29();
		$this->step30();
		$this->step31();
		$this->step32();
		$this->step33();
		$this->step34();
		$this->step35();
		$this->step36();
		$this->step37();
		$this->step38();
		$this->step39();
		$this->step40();
		$this->step41();
		$this->step42();
		$this->step43();
		$this->step44();
		$this->step45();
		$this->step46();
		$this->step47();
		$this->step48();
		$this->step49();
		$this->step50();
		$this->step51();
		$this->step52();
		$this->step53();
		$this->step54();
		$this->step55();
		$this->step56();
		$this->step57();
		$this->step58();
		$this->step59();
		$this->step60();
		$this->step61();
		$this->step62();
		$this->step63();
		$this->step64();
		$this->step65();
		$this->step66();
	}

	protected function step1(): void
	{
	}

	protected function step2(): void
	{
	}

	protected function step3(): void
	{
	}

	protected function step4(): void
	{
	}

	protected function step5(): void
	{
	}

	protected function step6(): void
	{
	}

	protected function step7(): void
	{
	}

	protected function step8(): void
	{
	}

	protected function step9(): void
	{
	}

	protected function step10(): void
	{
	}

	protected function step11(): void
	{
	}

	protected function step12(): void
	{
	}

	protected function step13(): void
	{
	}

	protected function step14(): void
	{
	}

	protected function step15(): void
	{
	}

	protected function step16(): void
	{
	}

	protected function step17(): void
	{
	}

	protected function step18(): void
	{
	}

	protected function step19(): void
	{
	}

	protected function step20(): void
	{
	}

	protected function step21(): void
	{
	}

	protected function step22(): void
	{
	}

	protected function step23(): void
	{
	}

	protected function step24(): void
	{
	}

	protected function step25(): void
	{
	}

	protected function step26(): void
	{
	}

	protected function step27(): void
	{
	}

	protected function step28(): void
	{
	}

	protected function step29(): void
	{
	}

	protected function step30(): void
	{
	}

	protected function step31(): void
	{
	}

	protected function step32(): void
	{
	}

	protected function step33(): void
	{
	}

	protected function step34(): void
	{
	}

	protected function step35(): void
	{
	}

	protected function step36(): void
	{
	}

	protected function step37(): void
	{
	}

	protected function step38(): void
	{
	}

	protected function step39(): void
	{
	}

	protected function step40(): void
	{
	}

	protected function step41(): void
	{
	}

	protected function step42(): void
	{
	}

	protected function step43(): void
	{
	}

	protected function step44(): void
	{
	}

	protected function step45(): void
	{
	}

	protected function step46(): void
	{
	}

	protected function step47(): void
	{
	}

	protected function step48(): void
	{
	}

	protected function step49(): void
	{
	}

	protected function step50(): void
	{
	}

	protected function step51(): void
	{
	}

	protected function step52(): void
	{
	}

	protected function step53(): void
	{
	}

	protected function step54(): void
	{
	}

	protected function step55(): void
	{
	}

	protected function step56(): void
	{
	}

	protected function step57(): void
	{
	}

	protected function step58(): void
	{
	}

	protected function step59(): void
	{
	}

	protected function step60(): void
	{
	}

	protected function step61(): void
	{
	}

	protected function step62(): void
	{
	}

	protected function step63(): void
	{
	}

	protected function step64(): void
	{
	}

	protected function step65(): void
	{
	}

	protected function step66(): void
	{
	}

	public function read(): void
	{
		\PHPStan\dumpType($this->getComponent('menu', false));
	}

}

PHP);
		$this->project->write('src/BareShelf.php', <<<'PHP'
<?php declare(strict_types = 1);

final class BareShelf extends Shelf
{

	protected function step66(): void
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
			'Shelf.php:348 Dumped type: Menu|null',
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
			if (strpos($message['message'], 'Dumped type') !== 0) {
				continue;
			}

			$findings[] = basename($message['file']) . ':' . $message['line'] . ' ' . $message['message'];
		}

		return $findings;
	}

}
