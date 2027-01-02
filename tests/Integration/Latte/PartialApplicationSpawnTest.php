<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_column;
use function array_map;

/**
 * PHP 8.6's partial function application: a call creating a closure, whose arguments the library never reads as Args.
 */
final class PartialApplicationSpawnTest extends BaseTestCase
{

	public function testPartialApplicationsAreCallablesNotCalls(): void
	{
		$project = ScratchProject::create('partial-application');
		try {
			$project->write('src/PfaPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class PfaPresenter extends Presenter
{

	public function renderDefault(): void
	{
		$set = $this->getTemplate()->setFile(?);
		$set(__DIR__ . '/default.latte');
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$add = $form->addText(?, 'Label');
		$add('name');
		$form->addText('real')->setRequired(?);

		return $form;
	}

}
PHP);
			$project->write('src/default.latte', "default\n");
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'fileExtensions' => ['php', 'latte'],
					'phpVersion' => 80600,
					'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
				],
				['src'],
			);
		} finally {
			$project->cleanup();
		}

		self::assertSame([], $result['errors'], $result['stderr']);
		self::assertStringNotContainsString('Warning', $result['stderr']);
		self::assertSame(
			['13: Template file discovery is opaque. | setFile argument is not statically resolvable.'],
			array_map(
				static fn (array $message): string => $message['line'] . ': ' . $message['message'],
				$result['messages'],
			),
		);
	}

	public function testAFileSetByACreatedClosureLeavesTheTemplateOpen(): void
	{
		$project = ScratchProject::create('created-set-file');
		try {
			$project->write('src/CreatedPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Presenter;

final class CreatedPresenter extends Presenter
{

	public function renderDefault(): void
	{
		$set = $this->getTemplate()->setFile(...);
		$set(__DIR__ . '/other.latte');
	}

}
PHP);
			$project->write('src/other.latte', "other\n");
			$project->write('loader.php', <<<'PHP'
<?php declare(strict_types = 1);

use Tests\OriPhpstan\Nette\Unit\Link\Fixtures\LinkContainer;

return new LinkContainer('App\*Presenter');
PHP);
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'fileExtensions' => ['php', 'latte'],
					'phpVersion' => 80100,
					'ignoreErrors' => [['identifier' => 'orisai.nette.containerLoader.missingService']],
					'orisai' => ['nette' => ['latte' => [
						'enabled' => true,
						'discovery' => ['enabled' => true],
						'templateFactoryContainerLoader' => $project->path('loader.php'),
					]]],
				],
				['src'],
			);
		} finally {
			$project->cleanup();
		}

		self::assertSame([], $result['errors'], $result['stderr']);
		self::assertSame(
			['orisai.nette.latte.fileDiscoveryOpaque'],
			array_column($result['messages'], 'identifier'),
		);
	}

	/**
	 * A partial application of every call the library reads the arguments of: no argument placeholder reaches code
	 * reading the arguments.
	 */
	public function testPartialApplicationsOfReadCallsAreNotReadAsCalls(): void
	{
		$project = ScratchProject::create('partial-application-reads');
		try {
			$project->write('src/Mailer.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

final class Mailer
{

}
PHP);
			$project->write('services.neon', "services:\n\tmailer: App\\Mailer\n");
			$project->write('container-loader.php', <<<'PHP'
<?php declare(strict_types = 1);

require_once __DIR__ . '/src/Mailer.php';

$loader = new Nette\DI\ContainerLoader(__DIR__ . '/container-cache', true);
$className = $loader->load(
	static function (Nette\DI\Compiler $compiler): void {
		$compiler->loadConfig(__DIR__ . '/services.neon');
	},
	'pfa',
);

return ['default' => new $className()];
PHP);
			$project->write('src/PfaReadsPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\DI\Container;

final class PfaReadsPresenter extends Presenter
{

	public function __construct(private Container $container)
	{
		parent::__construct();
	}

	public function actionDefault(): void
	{
		$this->container->getService(?);
		$this->container->getByType(?);
		$this->container->findByType(?);
		$this->container->findByTag(?);
		$this->container->hasService(?);
		$this->container->getParameters(...);
		$this->container->createInstance(?);
		$this->getComponent(?);
		$this->lookup(?);
		$this->link(?);
		$this->redirect(?);
		call_user_func(?, 1);
		\Closure::bind(?, $this);
		$this->getTemplate()->render(?);
		$this->onStartup(?);
		$this->getTemplate()->setFile(?);
		$this->template->form = new PfaForm();
	}

	public function renderDefault(): void
	{
		$form = $this['form'];
		$form->getValues(?);
		$form->setValues(?);
		$form->setDefaults(?);
		$form['name']->setValue(?);
		$form['name']->setDefaultValue(?);
		$form['size']->getControlPart(?);
		$form->getComponent(?);
		$form->addComponent(?, 'x');
		$this->template->form = $form;
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name')->addRule(?, null, 1);
		$form->addText('cast')->addRule(?);
		$form->addRadioList('size', null, ['s' => 'S'])->setItems(?);
		$form->addText('nullable')->setNullable(?);
		$form->addUpload('upload')->setRequired(?);
		$form->onSuccess[] = $this->saved(...);

		return $form;
	}

	private function saved(Form $form): void
	{
		$form->getValues(?);
	}

}
PHP);
			$project->write('src/PfaForm.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace App;

use Nette\Application\UI\Form;

final class PfaForm extends Form
{

	public function __construct()
	{
		parent::__construct();
		$this->addText(?, 'Label');
		$this->addText('a')->addRule(?);
		$this->addText('b')->setRequired(?);
	}

}
PHP);
			$project->write('src/default.latte', "{\$form->getValues()|noescape}\n");
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'fileExtensions' => ['php', 'latte'],
					'phpVersion' => 80600,
					'orisai' => ['nette' => [
						'latte' => ['enabled' => true, 'discovery' => ['enabled' => true]],
						'dic' => ['containerLoader' => $project->path('container-loader.php')],
					]],
				],
				['src'],
			);
		} finally {
			$project->cleanup();
		}

		self::assertSame([], $result['errors'], $result['stderr']);
		self::assertStringNotContainsString('Warning', $result['stderr']);
	}

}
