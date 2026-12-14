<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function in_array;
use function preg_replace;
use function sort;
use function sprintf;
use function str_replace;
use function strpos;
use function strtolower;
use const PHP_VERSION_ID;

// A renderer's own template property and an engine property the Latte domain names itself, so the tracing core keeps no
// field for them (orisai/phpstan-trace, a field the domain names): a template the constructor stores into the property
// and assigns every variable of is defined at the render, as it is where a render method does it; a template stored
// into the property is the renderer's template, what was registered on it included. A variable some constructor paths
// assign, or one only a method not every entry calls assigns, stays possibly undefined; a template property the domain
// does not name is the core's field, open as stored where the trace does not follow it. The project is closed, so a
// function calls the classes' outside callers: a public method no call reaches renders nothing there.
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
		$this->project->write('src/main.php', <<<'PHP'
<?php declare(strict_types = 1);

function main(
	Runner $runner,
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
	$runner->run(
		$unconditional,
		$plainUnconditional,
		$conditional,
		$constructedSometimes,
		$prepared,
		$plainPrepared,
		$local,
		$own,
		$engine,
		$filled,
	);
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
				'plain-prepared-view.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $a might not be'
					. ' defined. | PlainPrepared::render() assigns it only in PlainPrepared::prepare(), which a caller may'
					. ' run before.',
				'prepared-view.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $a might not be defined. |'
					. ' Prepared::render() assigns it only in Prepared::prepare(), which no lifecycle path of Prepared'
					. ' calls.',
			],
			$this->analyse(),
		);
	}

	// A class without a lifecycle may have its public methods run in any order, any number of times: what one registers
	// on the own template is possible at a render of another, what the constructor registers on every path stays
	// defined unless a method replaces the template, and what nothing registers stays undefined.
	public function testWhatAnotherPublicMethodOfAPlainClassRegistersIsPossible(): void
	{
		$this->project->write('src/PlainBase.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class PlainBase
{

	/** @var Nette\Application\UI\Template */
	public $template;

	protected Nette\Application\UI\TemplateFactory $factory;

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory, bool $flag)
	{
		$this->factory = $templateFactory;
		$this->template = $this->factory->createTemplate();
		$this->template->always = 'a';
		if ($flag) {
			$this->template->sometimes = 's';
		}
	}

	public function fillFromParent(): void
	{
		$this->template->parent = 'p';
	}

	public function render(): void
	{
		$this->template->render();
	}

}

PHP);
		$this->project->write('src/Filling.php', <<<'PHP'
<?php declare(strict_types = 1);

trait Filling
{

	public function fillFromTrait(): void
	{
		$this->template->trait = 't';
	}

}

PHP);
		$this->project->write('src/PlainEntries.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PlainEntries extends PlainBase
{

	use Filling;

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory, bool $flag)
	{
		parent::__construct($templateFactory, $flag);
		$this->template->setFile(__DIR__ . '/plain-entries.latte');
	}

	public function fill(): void
	{
		$this->template->other = 'o';
		$this->fillPrivately();
	}

	private function fillPrivately(): void
	{
		$this->template->private = 'p';
	}

	public function renderTwice(): void
	{
		$this->template->render();
		$this->template->late = 'l';
	}

	public static function create(Nette\Application\UI\TemplateFactory $templateFactory): self
	{
		$created = new self($templateFactory, true);
		$created->template->static = 's';

		return $created;
	}

}

PHP);
		$this->project->write(
			'src/plain-entries.latte',
			"{\$always}{\$sometimes}{\$parent}{\$trait}{\$other}{\$private}{\$late}{\$static}{\$nobody}\n",
		);
		$this->project->write('src/PlainReplaced.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PlainReplaced extends PlainBase
{

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory, bool $flag)
	{
		parent::__construct($templateFactory, $flag);
		$this->template->setFile(__DIR__ . '/plain-replaced.latte');
	}

	public function setTemplate(Nette\Application\UI\Template $template): void
	{
		$this->template = $template;
	}

}

PHP);
		$this->project->write('src/plain-replaced.latte', "{\$always}{\$nobody}\n");
		$this->project->write('src/PlainRecreated.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PlainRecreated extends PlainBase
{

	public function __construct(Nette\Application\UI\TemplateFactory $templateFactory, bool $flag)
	{
		parent::__construct($templateFactory, $flag);
		$this->template->setFile(__DIR__ . '/plain-recreated.latte');
	}

	public function reset(): void
	{
		$this->template = $this->factory->createTemplate();
		$this->template->setFile(__DIR__ . '/plain-recreated.latte');
		$this->template->fresh = 'f';
	}

}

PHP);
		$this->project->write('src/plain-recreated.latte', "{\$always}{\$fresh}{\$nobody}\n");
		$this->project->write('src/PlainRunner.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PlainRunner
{

	public function run(PlainEntries $entries, PlainReplaced $replaced, PlainRecreated $recreated, Nette\Application\UI\TemplateFactory $factory): void
	{
		$entries->fill();
		$entries->fillFromParent();
		$entries->fillFromTrait();
		$entries->render();
		$entries->renderTwice();
		PlainEntries::create($factory)->render();
		$replaced->setTemplate($factory->createTemplate());
		$replaced->render();
		$recreated->reset();
		$recreated->render();
	}

}

PHP);
		$this->project->write('src/main.php', <<<'PHP'
<?php declare(strict_types = 1);

function main(
	PlainRunner $runner,
	PlainEntries $entries,
	PlainReplaced $replaced,
	PlainRecreated $recreated,
	Nette\Application\UI\TemplateFactory $factory
): void
{
	$runner->run($entries, $replaced, $recreated, $factory);
}

PHP);

		self::assertSame(
			[
				'plain-entries.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $late might not be defined. |'
					. ' PlainBase::render() assigns it only in PlainEntries::renderTwice(), which a caller may run before.',
				'plain-entries.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $other might not be'
					. ' defined. | PlainBase::render() assigns it only in PlainEntries::fill(), which a caller may run'
					. ' before.',
				'plain-entries.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $parent might not be'
					. ' defined. | PlainBase::render() assigns it only in PlainBase::fillFromParent(), which a caller may'
					. ' run before.',
				'plain-entries.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $private might not be'
					. ' defined. | PlainBase::render() assigns it only in PlainEntries::fill(), which a caller may run'
					. ' before.',
				'plain-entries.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $sometimes might not be'
					. ' defined. | PlainBase::render() assigns it only conditionally in PlainBase::__construct().',
				'plain-entries.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $static might not be'
					. ' defined. | PlainBase::render() assigns it only in PlainEntries::create(), which a caller may run'
					. ' before.',
				'plain-entries.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $trait might not be'
					. ' defined. | PlainBase::render() assigns it only in PlainEntries::fillFromTrait(), which a caller may'
					. ' run before.',
				'plain-entries.latte:1 variable.undefined Undefined variable: $nobody',
				'plain-recreated.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $always might not be'
					. ' defined. | PlainBase::render() assigns it only before PlainRecreated::reset() replaces the'
					. ' template, which a caller may run before.',
				'plain-recreated.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $fresh might not be'
					. ' defined. | PlainBase::render() assigns it only in PlainRecreated::reset(), which a caller may run'
					. ' before.',
				'plain-recreated.latte:1 variable.undefined Undefined variable: $nobody',
				'plain-replaced.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $always might not be'
					. ' defined. | PlainBase::render() assigns it only before PlainReplaced::setTemplate() replaces the'
					. ' template, which a caller may run before.',
				'plain-replaced.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $nobody might not be'
					. ' defined. | Its renderer PlainReplaced replaces its template with one the trace does not follow in'
					. ' PlainReplaced::setTemplate(), so the variables of this template are not known completely.',
			],
			$this->analyse(),
		);
	}

	// A template a factory creates is followed wherever the trace types the factory (a constructor or method parameter,
	// a local, a getter, a static locator, an array item, a nullsafe call, the deprecated interface); one whose creation
	// it cannot attribute (a receiver nothing types, an interface returning no template, a template a parameter or an
	// unread call hands over) is open, never an orphan with certainly undefined variables.
	public function testATemplateFromAFactoryIsFollowedOrOpen(): void
	{
		$this->project->write('src/Locator.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Locator
{

	public static Nette\Application\UI\TemplateFactory $factory;

	/** @var array<string, mixed> */
	public static array $services = [];

	public static function factory(): Nette\Application\UI\TemplateFactory
	{
		return self::$factory;
	}

	/**
	 * @return mixed
	 */
	public static function get(string $name)
	{
		return self::$services[$name];
	}

}

PHP);
		$this->project->write('src/Maker.php', <<<'PHP'
<?php declare(strict_types = 1);

interface Maker
{

	public function make(): Nette\Application\UI\Template;

}

PHP);
		$this->project->write('src/LooseFactory.php', <<<'PHP'
<?php declare(strict_types = 1);

interface LooseFactory
{

	/**
	 * @return mixed
	 */
	public function createTemplate();

}

PHP);
		$create = static fn (string $file, string $created): string => '$t = ' . $created . '; $t->setFile(__DIR__ . \'/'
			. $file . '.latte\'); $t->a = 1; $t->render();';
		$shapes = [
			'ParamStored' => [
				'Nette\Application\UI\TemplateFactory $f',
				'$this->template = $f->createTemplate(); $this->template->setFile(__DIR__ . \'/param-stored.latte\');'
					. ' $this->template->a = 1;',
				'$this->template->render();',
			],
			'ParamLocal' => ['Nette\Application\UI\TemplateFactory $f', $create('param-local', '$f->createTemplate()')],
			'MethodParam' => [
				'',
				'',
				'',
				'public function show(Nette\Application\UI\TemplateFactory $f): void { '
					. $create('method-param', '$f->createTemplate()') . ' }',
			],
			'Getter' => [
				'Nette\Application\UI\TemplateFactory $f',
				'$this->f = $f; ' . $create('getter', '$this->getFactory()->createTemplate()'),
				'',
				'private function getFactory(): Nette\Application\UI\TemplateFactory { return $this->f; }',
			],
			'StaticLocator' => ['', $create('static-locator', 'Locator::factory()->createTemplate()')],
			'ServiceLocator' => ['', $create('service-locator', 'Locator::get(\'templateFactory\')->createTemplate()')],
			'ArrayItem' => [
				'Nette\Application\UI\TemplateFactory $f',
				'$this->factories = [\'x\' => $f]; ' . $create('array-item', '$this->factories[\'x\']->createTemplate()'),
			],
			'Legacy' => ['Nette\Application\UI\ITemplateFactory $f', $create('legacy', '$f->createTemplate()')],
			'Loose' => ['LooseFactory $f', $create('loose', '$f->createTemplate()')],
			'Made' => ['Maker $m', $create('made', '$m->make()')],
			'ParamTemplate' => [
				'',
				'',
				'',
				'public function show(Nette\Application\UI\Template $t): void { $t->setFile(__DIR__ . \'/param-template.latte\');'
					. ' $t->a = 1; $t->render(); }',
			],
		];
		if (PHP_VERSION_ID >= 80000) {
			$shapes['Nullsafe'] = [
				'?Nette\Application\UI\TemplateFactory $f',
				'$this->nullable = $f; $t = $this->nullable?->createTemplate(); if ($t === null) { return; }'
					. ' $t->setFile(__DIR__ . \'/nullsafe.latte\'); $t->a = 1; $t->render();',
			];
		}

		$expected = [];
		foreach ($shapes as $class => $shape) {
			$file = strtolower((string) preg_replace('~(?<=[a-z])(?=[A-Z])~', '-', $class));
			$this->project->write('src/' . $class . '.php', sprintf(
				<<<'PHP'
<?php declare(strict_types = 1);

class %s%s
{

	/** @var Nette\Application\UI\Template */
	public $template;

	private Nette\Application\UI\TemplateFactory $f;

	/** @var array<string, Nette\Application\UI\TemplateFactory> */
	private array $factories = [];

	private ?Nette\Application\UI\TemplateFactory $nullable = null;

	public function __construct(%s)
	{
		%s
	}

	public function render(): void
	{
		%s
	}

	%s

}

PHP,
				$class,
				$class === 'ParamStored' ? ' extends Nette\Application\UI\Control' : '',
				$shape[0],
				$shape[1],
				$shape[2] ?? '',
				$shape[3] ?? '',
			));
			$this->project->write('src/' . $file . '.latte', "{\$a}{\$b}\n");
			$expected[] = in_array($class, ['ServiceLocator', 'Loose', 'Made', 'ParamTemplate'], true)
				? $file . '.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $b might not be defined. | Its'
					. ' renderer ' . $class . ' renders a template the trace does not see created in ' . $class . '::'
					. ($shape[1] === '' ? 'show' : '__construct') . '(), so the variables of this template are not known'
					. ' completely.'
				: $file . '.latte:1 variable.undefined Undefined variable: $b';
		}

		$this->project->write('src/main.php', <<<'PHP'
<?php declare(strict_types = 1);

function main(
	MethodParam $methodParam,
	ParamTemplate $paramTemplate,
	Nette\Application\UI\TemplateFactory $factory,
	Nette\Application\UI\Template $template
): void
{
	$methodParam->show($factory);
	$paramTemplate->show($template);
}

PHP);

		sort($expected);
		$findings = [];
		foreach ($this->analyse() as $finding) {
			if (strpos($finding, '.latte:') !== false) {
				$findings[] = $finding;
			}
		}

		self::assertSame($expected, $findings);
	}

	// A template stored into the renderer's own template property is the own template from there on: what was registered
	// on it, its file and where it was created come with it, and a local holding it holds the own template. A later
	// setFile() on the own template replaces the file; a store on some paths brings its file on those paths only.
	public function testAnAdoptedTemplateBringsItsFile(): void
	{
		$shapes = [
			'AdoptedFile' => '$t = $this->templateFactory->createTemplate(); $t->a = 1;'
				. ' $t->setFile(__DIR__ . \'/adopted-file.latte\'); $this->template = $t; $this->template->render();',
			'AdoptedThenSet' => '$t = $this->templateFactory->createTemplate(); $t->a = 1;'
				. ' $t->setFile(__DIR__ . \'/adopted-unrendered.latte\'); $this->template = $t;'
				. ' $this->template->setFile(__DIR__ . \'/adopted-then-set.latte\'); $this->template->render();',
			'AdoptedSometimes' => '$this->template->setFile(__DIR__ . \'/adopted-own.latte\'); $this->template->o = 1;'
				. ' $t = $this->templateFactory->createTemplate(); $t->a = 1;'
				. ' $t->setFile(__DIR__ . \'/adopted-sometimes.latte\'); if ($this->flag) { $this->template = $t; }'
				. ' $this->template->render();',
			'AdoptedAlias' => '$t = $this->templateFactory->createTemplate(); $old = $this->template;'
				. ' $t->setFile(__DIR__ . \'/adopted-alias.latte\'); $this->template = $t; $t->a = 1; $old->o = 1;'
				. ' $this->template->render();',
		];
		foreach ($shapes as $class => $body) {
			$this->project->write('src/' . $class . '.php', <<<PHP
<?php declare(strict_types = 1);

final class $class extends Nette\Application\UI\Control
{

	/** @var Nette\Application\UI\Template */
	public \$template;

	private Nette\Application\UI\TemplateFactory \$templateFactory;

	private bool \$flag;

	public function __construct(Nette\Application\UI\TemplateFactory \$templateFactory, bool \$flag)
	{
		\$this->templateFactory = \$templateFactory;
		\$this->flag = \$flag;
	}

	public function render(): void
	{
		$body
	}

}

PHP);
		}

		foreach (
			['adopted-file', 'adopted-unrendered', 'adopted-then-set', 'adopted-own', 'adopted-sometimes', 'adopted-alias']
			as $file
		) {
			$this->project->write('src/' . $file . '.latte', '{$a}{$o}{$b}' . "\n");
		}

		self::assertSame(
			[
				'adopted-alias.latte:1 variable.undefined Undefined variable: $b',
				'adopted-alias.latte:1 variable.undefined Undefined variable: $o',
				'adopted-file.latte:1 variable.undefined Undefined variable: $b',
				'adopted-file.latte:1 variable.undefined Undefined variable: $o',
				'adopted-own.latte:1 variable.undefined Undefined variable: $a',
				'adopted-own.latte:1 variable.undefined Undefined variable: $b',
				'adopted-sometimes.latte:1 variable.undefined Undefined variable: $b',
				'adopted-then-set.latte:1 variable.undefined Undefined variable: $b',
				'adopted-then-set.latte:1 variable.undefined Undefined variable: $o',
				'adopted-unrendered.latte:1 orisai.nette.latte.possiblyUndefinedVariable Variable $a might not be defined.'
					. ' | AdoptedThenSet assigns it only elsewhere, as no lifecycle path of AdoptedThenSet renders this'
					. ' template.',
				'adopted-unrendered.latte:1 variable.undefined Undefined variable: $b',
				'adopted-unrendered.latte:1 variable.undefined Undefined variable: $o',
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
