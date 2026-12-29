<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteComponent;

use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_keys;
use function dirname;
use function explode;
use function in_array;
use function is_string;
use function ksort;
use function sprintf;
use function str_replace;
use function strlen;
use function substr;

/**
 * Every read of a literal child the fixture templates dump, typed with the component-Latte bridge and without it: each
 * listed difference is a narrowing.
 */
final class TemplateReadNarrowingSpawnTest extends BaseTestCase
{

	private const DUMPED = 'Dumped type: ';

	/**
	 * The renderers of shared.latte extend the abstract class rendering it, so in this open project the template reads
	 * as that class does.
	 */
	private const DIFFERENCES = [
		// Unrelated renderers, each giving its own factory's class, where their common class knows no such name.
		'unrelated.latte:1' => 'mixed~null -> SharedChild|SharedSpecialChild',
	];

	/** @var list<ScratchProject> */
	private array $projects = [];

	protected function tearDown(): void
	{
		foreach ($this->projects as $project) {
			$project->cleanup();
		}

		parent::tearDown();
	}

	public function testTheBridgeKeepsTheTypeTheRestOfTheAnalysisGives(): void
	{
		$with = $this->types(false);
		$without = $this->types(true);
		self::assertNotSame([], $with);
		// A row read by the key getContainers() gives (int|string) is the row.
		self::assertSame(
			'Tests\\OriPhpstan\\Nette\\Doubles\\Forms\\Form\\FormContainer{question: string}',
			$with['form.latte:19'],
		);
		self::assertSame('Nette\\Forms\\Controls\\TextInput', $with['form.latte:20']);
		// A replicator's getComponents() yields its rows and its own children.
		self::assertSame(
			'Tests\\OriPhpstan\\Nette\\Doubles\\Forms\\Form\\CustomSendButton'
				. '|Tests\\OriPhpstan\\Nette\\Doubles\\Forms\\Form\\FormContainer{question: string}',
			$with['form.latte:23'],
		);
		self::assertSame(array_keys($without), array_keys($with));

		$differences = [];
		foreach ($with as $key => $type) {
			if ($type !== $without[$key]) {
				$differences[$key] = $without[$key] . ' -> ' . $type;
			}
		}

		foreach ($differences as $key => $difference) {
			self::assertNotContains(
				explode(' -> ', $difference)[1],
				['Nette\\ComponentModel\\IComponent', 'Nette\\ComponentModel\\IComponent|null', 'mixed'],
				$key . ': the generic component type is no answer of the bridge',
			);
		}

		self::assertSame(self::DIFFERENCES, $differences);
	}

	/**
	 * @return array<string, string>
	 */
	private function types(bool $withoutBridge): array
	{
		$project = ScratchProject::create('template-read-narrowing');
		$this->projects[] = $project;
		self::seed($project);

		$includes = null;
		if ($withoutBridge) {
			$includes = [self::extensionWithoutBridge($project)];
		}

		$result = $project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'bootstrapFiles' => [
					dirname(__DIR__, 3) . '/tests/autoload.php',
					$project->path('src/autoload.php'),
				],
				'excludePaths' => [$project->path('src/autoload.php')],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'storePath' => $project->path('discovery'),
							],
						],
					],
				],
			],
			['src'],
			[],
			[],
			$includes,
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$types = [];
		$failures = [];
		foreach ($result['messages'] as $message) {
			$file = str_replace($project->path('src') . '/', '', $message['file']);
			if ($message['identifier'] === 'phpstan.dumpType') {
				self::assertArrayNotHasKey($file . ':' . $message['line'], $types);
				$types[$file . ':' . $message['line']] = substr($message['message'], strlen(self::DUMPED));
			} elseif (in_array($message['identifier'], ['offsetAccess.nonOffsetAccessible', 'method.notFound'], true)) {
				$failures[] = $file . ':' . $message['line'] . ' ' . $message['message'];
			}
		}

		self::assertSame([], $failures);
		ksort($types);

		return $types;
	}

	private static function extensionWithoutBridge(ScratchProject $project): string
	{
		$root = dirname(__DIR__, 3);
		$extension = Neon::decode(FileSystem::read($root . '/extension.neon'));
		$includes = [$root . '/' . VendorDirectory::name() . '/orisai/phpstan-trace/extension.neon'];
		foreach ($extension['includes'] as $include) {
			if (
				is_string($include)
				&& !in_array($include, ['config/latteComponent.neon', 'config/latteLink.neon'], true)
			) {
				$includes[] = $root . '/' . $include;
			}
		}

		$extension['includes'] = $includes;
		// The component area asks the bridge whom a template acts for.
		$bridge = Neon::decode(FileSystem::read($root . '/config/latteComponent.neon'));
		foreach (['latteComponentRenderers', 'latteComponentActors'] as $service) {
			$extension['services'][$service] = $bridge['services'][$service];
		}

		$project->write('extension-without-bridge.neon', Neon::encode($extension, true));

		return $project->path('extension-without-bridge.neon');
	}

	private static function seed(ScratchProject $project): void
	{
		$project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
		$project->write('src/FormWidget.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

final class FormWidget extends Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/form.latte');
		$template->render();
	}

	public function createComponentForm(): Form
	{
		$form = new AppForm();
		$rows = $form->addDynamic('questions', static function (FormContainer $container): void {
			$container->addText('question');
		}, 1);
		$rows->addSubmit('add');
		$knockOut = $form->addContainer('knockOut');
		$knockOut->addCheckbox('icons');
		$knockOut->addDynamic('areas', static function (FormContainer $container): void {
			$container->addText('area');
		});
		$form->addSubmit('send');

		return $form;
	}

}

PHP);
		$project->write('src/form.latte', <<<'LATTE'
{do \PHPStan\dumpType($control['form'])}
{do \PHPStan\dumpType($control['form']['questions'])}
{do \PHPStan\dumpType($control['form']['questions']['add'])}
{var $addButton = $control['form']['questions']['add']}
{do \PHPStan\dumpType($addButton)}
{do \PHPStan\dumpType($control['form']['questions']->getContainers())}
{var $container = $control['form']['knockOut']}
{do \PHPStan\dumpType($container)}
{do \PHPStan\dumpType($container['icons'])}
{do \PHPStan\dumpType($container['icons']->getLabelPart())}
{do \PHPStan\dumpType($container['areas']->getContainers())}
{do \PHPStan\dumpType($control['form']['knockOut']['areas'])}
{do \PHPStan\dumpType($control->getComponent('form')->getComponent('knockOut'))}
{do \PHPStan\dumpType($control->getComponent('form')['questions'])}
{do \PHPStan\dumpType($control->getComponent('form', false))}
{do \PHPStan\dumpType($control->offsetGet('form')['send'])}
{var $form = $control['form']}
{foreach $form['questions']->getContainers() as $id => $row}
{do \PHPStan\dumpType($form['questions'][$id])}
{do \PHPStan\dumpType($form['questions'][$id]['question'])}
{/foreach}
{foreach $form['questions']->getComponents() as $child}
{do \PHPStan\dumpType($child)}
{/foreach}

LATTE);
		$project->write('src/SharedChild.php', self::childSource('SharedChild'));
		$project->write('src/SharedSpecialChild.php', self::childSource('SharedSpecialChild'));
		$project->write('src/SharedBase.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

abstract class SharedBase extends Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/shared.latte');
		$template->render();
	}

	protected function createComponentChild(): Nette\Application\UI\Control
	{
		return new SharedChild();
	}

	protected function createComponentSearch(): Form
	{
		$form = new Form();
		$form->addText('query');

		return $form;
	}

}

PHP);
		$project->write('src/SharedA.php', <<<'PHP'
<?php declare(strict_types = 1);

final class SharedA extends SharedBase
{

	protected function createComponentChild(): SharedSpecialChild
	{
		return new SharedSpecialChild();
	}

	protected function createComponentExtra(): SharedChild
	{
		return new SharedChild();
	}

}

PHP);
		$project->write('src/SharedB.php', <<<'PHP'
<?php declare(strict_types = 1);

final class SharedB extends SharedBase
{

	protected function createComponentExtra(): SharedChild
	{
		return new SharedChild();
	}

}

PHP);
		$project->write('src/shared.latte', <<<'LATTE'
{do \PHPStan\dumpType($control['child'])}
{do \PHPStan\dumpType($control['extra'])}
{do \PHPStan\dumpType($control['search'])}
{do \PHPStan\dumpType($control['search']['query'])}

LATTE);
		foreach (['UnrelatedA' => 'SharedChild', 'UnrelatedB' => 'SharedSpecialChild'] as $class => $child) {
			$project->write(sprintf('src/%s.php', $class), sprintf(<<<'PHP'
<?php declare(strict_types = 1);

final class %s extends Nette\Application\UI\Control
{

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/unrelated.latte');
		$template->render();
	}

	protected function createComponentChild(): %s
	{
		return new %s();
	}

}

PHP, $class, $child, $child));
		}

		$project->write('src/unrelated.latte', "{do \\PHPStan\\dumpType(\$control['child'])}\n");
		$project->write('src/BasePresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class BasePresenter extends Nette\Application\UI\Presenter
{

	public function formatTemplateClass(): string
	{
		return Nette\Bridges\ApplicationLatte\DefaultTemplate::class;
	}

	public function renderDefault(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/page.latte');
	}

	protected function createComponentMenu(): SharedChild
	{
		return new SharedChild();
	}

}

PHP);
		$project->write('src/HomePresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class HomePresenter extends BasePresenter
{

}

PHP);
		$project->write('src/page.latte', <<<'LATTE'
{do \PHPStan\dumpType($presenter['menu'])}
{do \PHPStan\dumpType($control['menu'])}
{do \PHPStan\dumpType($presenter->getComponent('menu', false))}

LATTE);
	}

	private static function childSource(string $className): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class $className extends Nette\Application\UI\Control
{

	public function render(): void
	{
	}

}

PHP;
	}

}
