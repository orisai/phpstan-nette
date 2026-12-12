<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function in_array;
use function sort;
use function str_replace;

// A renderer's own template property and an engine property the Latte domain names itself, so the tracing core keeps no
// field for them (orisai/phpstan-trace, a field the domain names): a template the constructor stores into the property
// and assigns every variable of is defined at the render, as it is where a render method does it; a template stored
// into the property is the renderer's template, what was registered on it included. A variable some constructor paths
// assign, or one only a method not every entry calls assigns, stays possibly undefined; a template property the domain
// does not name is the core's field, open as stored where the trace does not follow it.
final class RendererTemplatePropertySpawnTest extends BaseTestCase
{

	private const UNRELATED_IDENTIFIERS = [
		'shipmonk.deadMethod',
		'shipmonk.deadProperty.neverRead',
		'property.onlyWritten',
	];

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('renderer-template-property');
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testATemplateTheConstructorStoresIntoTheRenderersPropertyIsTheRenderersTemplate(): void
	{
		$this->project->write('src/Repository.php', <<<'PHP'
<?php declare(strict_types = 1);

interface Repository
{

	/**
	 * @throws RuntimeException
	 */
	public function load(): string;

}

PHP);
		$this->writeRenderer('Unconditional', 'Nette\Application\UI\Control', <<<'PHP'
		$this->template = $this->templateFactory->createTemplate();
		$this->template->setFile(__DIR__ . '/unconditional-view.latte');
		$this->template->a = 'a';
		$this->template->b = $this->repository->load();
		$this->template->c = fn (): string => 'c';
		if ($this->flag) {
			$x = 1;
		} elseif ($this->repository->load() === '') {
			$x = 2;
		}

		$this->template->d = 'd';
PHP);
		$this->project->write('src/unconditional-view.latte', "{\$a}{\$b}{(\$c)()}{\$d}\n");
		$this->writeRenderer('PlainUnconditional', null, <<<'PHP'
		$this->template = $this->templateFactory->createTemplate();
		$this->template->setFile(__DIR__ . '/plain-unconditional-view.latte');
		$this->template->a = 'a';
		$this->template->b = $this->repository->load();
PHP);
		$this->project->write('src/plain-unconditional-view.latte', "{\$a}{\$b}\n");
		$this->writeRenderer('Conditional', 'Nette\Application\UI\Control', <<<'PHP'
		$this->template = $this->templateFactory->createTemplate();
		$this->template->setFile(__DIR__ . '/conditional-view.latte');
		$this->template->a = 'a';
		if ($this->flag) {
			$this->template->b = 'b';
		}
PHP);
		$this->project->write('src/conditional-view.latte', "{\$a}{\$b}\n");
		$this->writeRenderer('ConstructedSometimes', 'Nette\Application\UI\Control', <<<'PHP'
		$this->template = $this->templateFactory->createTemplate();
		$this->template->setFile(__DIR__ . '/constructed-sometimes-view.latte');
		$this->template->a = 'a';
PHP, 'if ($flag) { $this->prepareTemplate(); }');
		$this->project->write('src/constructed-sometimes-view.latte', "{\$a}\n");
		$this->writeRenderer('Prepared', 'Nette\Application\UI\Control', <<<'PHP'
		$this->template = $this->templateFactory->createTemplate();
		$this->template->setFile(__DIR__ . '/prepared-view.latte');
		$this->template->a = 'a';
PHP, '', true);
		$this->project->write('src/prepared-view.latte', "{\$a}\n");
		$this->writeRenderer('PlainPrepared', null, <<<'PHP'
		$this->template = $this->templateFactory->createTemplate();
		$this->template->setFile(__DIR__ . '/plain-prepared-view.latte');
		$this->template->a = 'a';
PHP, '', true);
		$this->project->write('src/plain-prepared-view.latte', "{\$a}\n");
		$this->writeRenderer('Local', 'Nette\Application\UI\Control', <<<'PHP'
		$template = $this->templateFactory->createTemplate();
		$template->setFile(__DIR__ . '/local-view.latte');
		$template->a = 'a';
		$this->template = $template;
PHP);
		$this->project->write('src/local-view.latte', "{\$a}\n");
		$this->writeRenderer('Own', 'Nette\Application\UI\Control', <<<'PHP'
		$this->template = $this->createTemplate();
		$this->template->setFile(__DIR__ . '/own-view.latte');
		$this->template->a = 'a';
PHP);
		$this->project->write('src/own-view.latte', "{\$a}\n");
		$this->project->write('src/EngineHolder.php', <<<'PHP'
<?php declare(strict_types = 1);

final class EngineHolder
{

	private Latte\Engine $latte;

	public function __construct()
	{
		$this->latte = new Latte\Engine();
		$this->latte->addFilter('shout', fn (string $s): string => strtoupper($s));
	}

	public function show(): void
	{
		$this->latte->render(__DIR__ . '/engine-view.latte', ['name' => 'x']);
	}

}

PHP);
		$this->project->write('src/engine-view.latte', "{\$name|shout}\n");
		$this->project->write('src/Filled.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Filled extends Nette\Application\UI\Control
{

	/** @var Nette\Application\UI\Template */
	private $held;

	private Nette\Application\UI\TemplateFactory $templateFactory;

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory)
	{
		$this->templateFactory = $templateFactory;
		$this->held = $this->templateFactory->createTemplate();
		$this->held->setFile(__DIR__ . '/filled-view.latte');
	}

	public function fill(): void
	{
		$this->held->a = 'a';
	}

	public function render(): void
	{
		$this->held->render();
	}

}

PHP);
		$this->project->write('src/filled-view.latte', "{\$a}\n");
		$this->project->write('src/Runner.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Runner
{

	public function run(
		Unconditional $unconditional,
		PlainUnconditional $plainUnconditional,
		Conditional $conditional,
		ConstructedSometimes $constructedSometimes,
		Prepared $prepared,
		PlainPrepared $plainPrepared,
		Local $local,
		Own $own,
		EngineHolder $engine,
		Filled $filled
	): void
	{
		$unconditional->render();
		$plainUnconditional->render();
		$conditional->render();
		$constructedSometimes->render();
		$prepared->prepare();
		$prepared->render();
		$plainPrepared->prepare();
		$plainPrepared->render();
		$local->render();
		$own->render();
		$engine->show();
		$filled->fill();
		$filled->render();
	}

}

PHP);

		self::assertSame(
			[
				'conditional-view.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $b might not be defined.'
					. ' | Conditional::render() assigns it only conditionally in Conditional::prepareTemplate().',
				'constructed-sometimes-view.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $a might not'
					. ' be defined. | ConstructedSometimes::render() assigns it on some of its renders reaching this'
					. ' template only.',
				'filled-view.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $a might not be defined. |'
					. ' Its renderer Filled stores the template where the trace does not follow it in'
					. ' Filled::__construct(), so the variables of this template are not known completely.',
				// Every public method of a class other than a control or a presenter is a way into it on its own, so a
				// render does not see what another method registered (follow-ups.md, "A renderer's other ways in").
				'plain-prepared-view.latte:1 variable.undefined Undefined variable: $a',
				'prepared-view.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $a might not be defined. |'
					. ' Prepared::render() assigns it only in Prepared::prepare(), which no lifecycle path of Prepared'
					. ' calls.',
			],
			$this->analyse(),
		);
	}

	private function writeRenderer(
		string $class,
		?string $parent,
		string $prepare,
		string $construct = '$this->prepareTemplate();',
		bool $preparedOutside = false
	): void
	{
		$extends = $parent === null ? '' : ' extends ' . $parent;
		$prepareMethod = $preparedOutside ? <<<'PHP'

	public function prepare(): void
	{
		$this->prepareTemplate();
	}

PHP : '';
		$this->project->write('src/' . $class . '.php', <<<PHP
<?php declare(strict_types = 1);

class $class$extends
{

	/** @var Nette\\Application\\UI\\Template */
	public \$template;

	private Nette\\Application\\UI\\TemplateFactory \$templateFactory;

	private Repository \$repository;

	private bool \$flag;

	public function __construct(
		Nette\\Application\\UI\\TemplateFactory \$templateFactory,
		Repository \$repository,
		bool \$flag
	)
	{
		\$this->templateFactory = \$templateFactory;
		\$this->repository = \$repository;
		\$this->flag = \$flag;
		$construct
	}

	protected function prepareTemplate(): void
	{
$prepare
	}
$prepareMethod
	public function render(): void
	{
		\$this->template->render();
	}

}

PHP);
	}

	/**
	 * @return list<string>
	 */
	private function analyse(): array
	{
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'projectType' => 'closed',
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => ['enabled' => true]]],
			],
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			if (in_array($message['identifier'], self::UNRELATED_IDENTIFIERS, true)) {
				continue;
			}

			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . $message['identifier'] . ' ' . $message['message'];
		}

		sort($findings);

		return $findings;
	}

}
