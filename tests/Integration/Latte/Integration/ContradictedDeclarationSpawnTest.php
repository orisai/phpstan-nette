<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_replace_recursive;
use function dirname;
use function preg_replace;
use function sort;
use function str_replace;
use function strncmp;
use function strpos;

/**
 * A declaration of a template variable is compared with every value PHP code and the including templates give to it.
 */
final class ContradictedDeclarationSpawnTest extends BaseTestCase
{

	private const TYPES = <<<'PHP'
<?php declare(strict_types = 1);

final class Cat
{

	public function meow(): string
	{
		return '';
	}

}

final class Dog
{

	public function bark(): string
	{
		return '';
	}

}

/** @orisai-nette-component-generic */ class HomeForm extends Nette\Application\UI\Form
{

}

/** @orisai-nette-component-generic */ class OtherForm extends Nette\Application\UI\Form
{

	public function other(): string
	{
		return '';
	}

}

PHP;

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('contradicted-declaration');
		$this->project->write('mapping-loader.php', <<<'PHP'
<?php declare(strict_types = 1);

return [
	'scratch' => new class extends \Nette\DI\Container {

		public function getByType(string $type, bool $throw = true): ?object
		{
			$factory = new \Nette\Application\PresenterFactory();
			$factory->setMapping(['*' => '*Presenter']);

			return $factory instanceof $type ? $factory : null;
		}

	},
];

PHP);
		$this->project->write('src/types.php', self::TYPES);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testEveryWayAValueArrivesIsComparedWithTheHeadDeclarations(): void
	{
		$this->presenter('Home', <<<'PHP'
	/** @var Cat|null */
	private $maybe;

	public function renderDefault(): void
	{
		$this->template->cat = new Dog();
		$this->template->add('added', 5);
		$this->template->setParameters(['params' => 5]);
		$this->template->nullable = $this->maybe;
		$this->template->fits = new Cat();
		$this->template->dflt = 'x';
		$this->template->inBlock = 'x';
		if ($this->getParameter('some') !== null) {
			$this->template->some = new Dog();
		}
	}
PHP);
		$this->project->write(
			'src/templates/Home/default.latte',
			"{varType Cat \$cat}\n{varType string \$added}\n{varType string \$params}\n{varType Cat \$nullable}\n"
				. "{varType Cat \$fits}\n{varType Cat \$some}\n{varType Dog \$presenter}\n{varType int \$notGiven}\n"
				. "{default int \$dflt = 1}\n{\$cat->meow()}{\$added}{\$params}{\$nullable->meow()}{\$fits->meow()}\n"
				. "{block content}{varType int \$inBlock}{\$inBlock + 1}{/block}\n",
		);

		self::assertSame(
			[
				'templates/Home/default.latte:1 renderTypeMismatch Variable $cat (Cat) does not accept Dog. | It gets Dog from `$this->template->cat = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
				'templates/Home/default.latte:11 renderTypeMismatch Variable $inBlock (int) does not accept string. | It gets string from `$this->template->inBlock = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
				"templates/Home/default.latte:2 renderTypeMismatch Variable \$added (string) does not accept int. | It gets int from `\$this->template->add('added', …)` in HomePresenter::renderDefault() (src/HomePresenter.php).",
				"templates/Home/default.latte:3 renderTypeMismatch Variable \$params (string) does not accept int. | It gets int from `\$this->template->setParameters(['params' => …])` in HomePresenter::renderDefault() (src/HomePresenter.php).",
				'templates/Home/default.latte:4 renderPossibleTypeMismatch Variable $nullable (Cat) might not accept Cat|null. | It gets Cat|null from `$this->template->nullable = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
				'templates/Home/default.latte:6 renderTypeMismatch Variable $some (Cat) does not accept Dog. | It gets Dog from `$this->template->some = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
				'templates/Home/default.latte:7 renderTypeMismatch Variable $presenter (Dog) does not accept HomePresenter. | It gets HomePresenter from the template factory for HomePresenter.',
				'templates/Home/default.latte:9 renderTypeMismatch Variable $dflt (int) does not accept string. | It gets string from `$this->template->dflt = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
			],
			$this->analyse(['bootstrapFiles' => [
				dirname(__DIR__, 4) . '/tests/autoload.php',
				$this->project->path('src/types.php'),
				$this->project->path('src/HomePresenter.php'),
			]]),
		);
	}

	public function testTheParametersOfATemplateAreCompared(): void
	{
		$this->presenter('Home', <<<'PHP'
	public function renderDefault(): void
	{
		$this->template->cat = new Dog();
		$this->template->count = 'x';
		$this->template->any = 5;
	}
PHP);
		$this->project->write(
			'src/templates/Home/default.latte',
			"{parameters Cat \$cat, int \$count = 5, \$any}\n{\$cat->meow()}{\$count + 1}\n",
		);

		self::assertSame(
			[
				'templates/Home/default.latte:1 renderTypeMismatch Variable $cat (Cat) does not accept Dog. | It gets Dog from `$this->template->cat = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
				'templates/Home/default.latte:1 renderTypeMismatch Variable $count (int) does not accept string. | It gets string from `$this->template->count = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
			],
			$this->analyse(),
		);
	}

	public function testSomeRendersPassingAContradictingValueMakeItPossible(): void
	{
		$this->project->write('src/Mailer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Mailer
{

	/** @var Latte\Engine */
	private $latte;

	public function __construct(Latte\Engine $latte)
	{
		$this->latte = $latte;
	}

	public function all(): string
	{
		return $this->latte->renderToString(__DIR__ . '/all.latte', ['x' => 5]);
	}

	public function good(): string
	{
		return $this->latte->renderToString(__DIR__ . '/some.latte', ['x' => 'ok']);
	}

	public function bad(): string
	{
		return $this->latte->renderToString(__DIR__ . '/some.latte', ['x' => 5]);
	}

	/**
	 * @param array<string, mixed> $more
	 * @param mixed $stated
	 */
	public function unknown($untyped, array $more, $stated): string
	{
		return $this->latte->renderToString(__DIR__ . '/unknown.latte', ['x' => $untyped, 'y' => $stated])
			. $this->latte->renderToString(__DIR__ . '/open.latte', $more);
	}

	public function many(): string
	{
		return $this->latte->renderToString(__DIR__ . '/many.latte', ['x' => 1])
			. $this->two() . $this->three() . $this->four();
	}

	private function two(): string
	{
		return $this->latte->renderToString(__DIR__ . '/many.latte', ['x' => 1.5]);
	}

	private function three(): string
	{
		return $this->latte->renderToString(__DIR__ . '/many.latte', ['x' => null]);
	}

	private function four(): string
	{
		return $this->latte->renderToString(__DIR__ . '/many.latte', ['x' => []]);
	}

}

PHP);
		foreach (['all', 'some', 'open', 'many'] as $name) {
			$this->project->write('src/' . $name . '.latte', "{varType string \$x}\n{\$x}\n");
		}

		$this->project->write('src/unknown.latte', "{varType string \$x}\n{varType string \$y}\n{\$x}{\$y}\n");

		$from = static fn (string $type, string $method, string $more = ''): string => 'It gets ' . $type . $more
			. " from `\$this->latte->renderToString(…, ['x' => …])` in Mailer::" . $method . '() (src/Mailer.php).';
		self::assertSame(
			[
				'all.latte:1 renderTypeMismatch Variable $x (string) does not accept int. | ' . $from('int', 'all'),
				'many.latte:1 renderTypeMismatch Variable $x (string) does not accept array|float|int|null. | • '
					. $from('array', 'four') . "\n• " . $from('int', 'many') . "\n• " . $from('null', 'three')
					. "\n• And from 1 more.",
				'some.latte:1 renderPossibleTypeMismatch Variable $x (string) might not accept int. | • '
					. $from('int', 'bad') . "\n• " . $from('string', 'good', ', which it accepts,'),
			],
			$this->analyse(),
		);
	}

	public function testAStatedMixedIsComparedAsTheRuleLevelSays(): void
	{
		$this->presenter('Home', <<<'PHP'
	/** @var mixed */
	private $stated;

	/** @var Dog|Cat */
	private $either;

	private $untyped;

	public function renderDefault(): void
	{
		$this->template->stated = $this->stated;
		$this->template->untyped = $this->untyped;
		$this->template->either = $this->either;
	}
PHP);
		$this->project->write(
			'src/templates/Home/default.latte',
			"{varType Cat \$stated}\n{varType Cat \$untyped}\n{varType Cat \$either}\n",
		);
		$from = static fn (string $name): string => ' from `$this->template->' . $name
			. ' = …` in HomePresenter::renderDefault() (src/HomePresenter.php).';
		$either = 'templates/Home/default.latte:3 renderPossibleTypeMismatch Variable $either (Cat) might not accept Cat|Dog. | It gets Cat|Dog'
			. $from('either');

		self::assertSame([], $this->analyse(['level' => 6]));
		self::assertSame([$either], $this->analyse(['level' => 7]));
		self::assertSame(
			[
				'templates/Home/default.latte:1 renderPossibleTypeMismatch Variable $stated (Cat) might not accept mixed. | It gets mixed'
					. $from('stated'),
				$either,
			],
			$this->analyse(['level' => 9]),
		);
	}

	public function testAContradictedFormIsReportedOnce(): void
	{
		$this->presenter('Home', <<<'PHP'
	public function renderDefault(): void
	{
		$this->template->form = $this['edit'];
	}

	public function renderSome(): void
	{
		$this->template->form = $this->getParameter('some') !== null ? $this['edit'] : $this['fit'];
	}

	protected function createComponentEdit(): HomeForm
	{
		$form = new HomeForm();
		$form->addText('name');

		return $form;
	}

	protected function createComponentFit(): OtherForm
	{
		$form = new OtherForm();
		$form->addText('name');

		return $form;
	}
PHP);
		$template = "{varType OtherForm \$form}\n{form \$form}\n{input name}{input nmae}\n{/form}\n{\$form->other()}\n"
			. "{\$form['name']->getValue()}\n";
		$this->project->write('src/templates/Home/default.latte', $template);
		$this->project->write('src/templates/Home/some.latte', $template);

		self::assertSame(
			[
				'templates/Home/default.latte:1 renderTypeMismatch Variable $form (OtherForm) does not accept HomeForm. | It gets HomeForm from `$this->template->form = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
				'templates/Home/some.latte:1 renderPossibleTypeMismatch Variable $form (OtherForm) might not accept HomeForm|OtherForm. | It gets HomeForm|OtherForm from `$this->template->form = …` in HomePresenter::renderSome() (src/HomePresenter.php).',
				"templates/Home/some.latte:3 component.noSuchComponent Control 'nmae' does not exist on form '\$form' (HomePresenter).",
			],
			$this->analyse(),
		);
	}

	public function testAPropertyOfATemplateClassIsADeclaration(): void
	{
		$this->project->write('src/TypedTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

class TypedTemplate extends Nette\Bridges\ApplicationLatte\Template
{

	/** @var Cat */
	public $cat;

	/** @var int */
	public $count;

}

PHP);
		$this->project->write('src/TypedControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class TypedControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->cat = new Dog();
		$this->template->count = 1;
		$this->template->render(__DIR__ . '/typed.latte', ['count' => 'x']);
	}

}

PHP);
		$this->project->write('src/typed.latte', "{\$count}\n");
		$this->presenter('Home', <<<'PHP'
	public function renderDefault(): void
	{
		$this->template->cat = new Dog();
		$this->template->count = 1;
	}
PHP);
		$this->project->write(
			'src/templates/Home/default.latte',
			"{templateType TypedTemplate}\n{\$cat->meow()}{\$count}\n",
		);

		self::assertSame(
			[
				'TypedControl.php:10 renderTypeMismatch Property TypedTemplate::$count (int) does not accept string.',
				'TypedControl.php:8 renderTypeMismatch Property TypedTemplate::$cat (Cat) does not accept Dog.',
				'templates/Home/default.latte:1 renderTypeMismatch Property TypedTemplate::$cat (Cat) does not accept Dog. | It gets Dog from `$this->template->cat = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
				'templates/Home/default.latte:1 templateTypeMismatch Template declares {templateType TypedTemplate} but renderer HomePresenter pairs Nette\Bridges\ApplicationLatte\DefaultTemplate.',
			],
			$this->analyse(['bootstrapFiles' => [
				dirname(__DIR__, 4) . '/tests/autoload.php',
				$this->project->path('src/types.php'),
				$this->project->path('src/TypedTemplate.php'),
				$this->project->path('src/TypedControl.php'),
			], 'ignoreErrors' => [['identifier' => 'method.nonObject', 'reportUnmatched' => false]]]),
		);
	}

	public function testAnIncludeIsComparedWithTheTypesWhereItStands(): void
	{
		$this->presenter('Home', <<<'PHP'
	/** @var Cat|null */
	private $maybe;

	public function renderDefault(): void
	{
		$this->template->cat = $this->maybe;
		$this->template->dog = new Dog();
	}
PHP);
		$this->project->write(
			'src/templates/Home/default.latte',
			"{include 'cat.latte'}\n{if \$cat !== null}{include 'cat.latte'}{include 'cat.latte', cat: \$cat}{/if}\n"
				. "{include 'cat.latte', cat: \$cat}\n{include 'cat.latte', cat: \$dog->bark()}\n"
				. "{include 'cat.latte', cat: new Dog}\n{include 'cat.latte', cat: \$dog}\n",
		);
		$this->project->write('src/templates/Home/cat.latte', "{varType Cat \$cat}\n{\$cat->meow()}\n");

		$certain = static fn (string $type): string => 'includeTypeMismatch Variable $cat provided as ' . $type
			. " does not match declared type Cat in 'src/templates/Home/cat.latte'.";
		$possible = "includePossibleTypeMismatch Variable \$cat provided as Cat|null might not match declared type Cat in 'src/templates/Home/cat.latte'.";
		self::assertSame(
			[
				'templates/Home/default.latte:1 ' . $possible,
				'templates/Home/default.latte:3 ' . $possible,
				'templates/Home/default.latte:4 ' . $certain('string'),
				'templates/Home/default.latte:5 ' . $certain('Dog'),
				'templates/Home/default.latte:6 ' . $certain('Dog'),
			],
			$this->analyse(),
		);
	}

	public function testAnIncluderHandingOnAFittingValueMakesTheFindingPossible(): void
	{
		$this->presenter('Home', <<<'PHP'
	public function renderDefault(): void
	{
		$this->template->x = 5;
	}

	public function renderOther(): void
	{
		$this->template->x = 'x';
	}
PHP);
		$this->project->write('src/templates/Home/default.latte', "{varType string \$x}\n{\$x}\n");
		$this->project->write('src/templates/Home/other.latte', "{include 'default.latte'}\n");

		self::assertSame(
			[
				'templates/Home/default.latte:1 renderPossibleTypeMismatch Variable $x (string) might not accept int. | It gets int from `$this->template->x = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
			],
			$this->analyse(),
		);
	}

	public function testAValueNotKnownToGetToTheTemplateIsNoCertainContradiction(): void
	{
		$this->project->write('src/Exporter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Exporter
{

	/** @var Latte\Engine */
	private $latte;

	public function __construct(Latte\Engine $latte)
	{
		$this->latte = $latte;
	}

	public function export(string $type): string
	{
		return $this->latte->renderToString(__DIR__ . '/export/list-' . $type . '.latte', ['x' => 5]);
	}

}

PHP);
		$this->project->write(
			'src/export/list-csv.latte',
			"{varType string \$x}\n{varType string \$presenter}\n{\$x}\n",
		);
		$this->presenter('Home', <<<'PHP'
	public function actionGone(): void
	{
		$this->template->x = 5;
		$this->redirect('default');
	}

	public function renderDefault(): void
	{
		$this->template->x = 5;
	}
PHP, '');
		$this->project->write('src/templates/Home/gone.latte', "{varType string \$x}\n{\$x}\n");
		$this->project->write(
			'src/templates/Home/default.latte',
			"{varType HomePresenter&Countable \$presenter}\n{varType array< \$x}\n",
		);

		self::assertSame(
			[
				"HomePresenter.php:11 unsentTemplateSetup Template variable \$x is assigned on paths that send no template. | Every path of action 'gone' running it redirects or sends another response.",
				"export/list-csv.latte:1 renderPossibleTypeMismatch Variable \$x (string) might not accept int. | It gets int from `\$this->latte->renderToString(…, ['x' => …])` in Exporter::export() (src/Exporter.php).",
			],
			$this->analyse(['bootstrapFiles' => [
				dirname(__DIR__, 4) . '/tests/autoload.php',
				$this->project->path('src/types.php'),
				$this->project->path('src/HomePresenter.php'),
			]]),
		);
	}

	public function testANullAssignedOnSomePathsIsReportedFromTheLevelCheckingNullOn(): void
	{
		$this->presenter('Home', <<<'PHP'
	public function renderDefault(): void
	{
		$this->template->cat = new Cat();
		if ($this->getParameter('none') !== null) {
			$this->template->setParameters(['cat' => null]);
		}
	}
PHP);
		$this->project->write('src/templates/Home/default.latte', "{varType Cat \$cat}\n{\$cat->meow()}\n");

		self::assertSame([], $this->analyse(['level' => 7]));
		$from = ' in HomePresenter::renderDefault() (src/HomePresenter.php).';
		self::assertSame(
			[
				'templates/Home/default.latte:1 renderPossibleTypeMismatch Variable $cat (Cat) might not accept null. | • It gets null from `$this->template->setParameters([\'cat\' => …])`'
					. $from . "\n• It gets Cat, which it accepts, from `\$this->template->cat = …`" . $from,
			],
			$this->analyse(['level' => 8]),
		);
	}

	public function testAListOfOtherItemsContradictsThoughBothMayBeEmpty(): void
	{
		$this->presenter('Home', <<<'PHP'
	/** @var list<Dog> */
	private $dogs = [];

	public function renderDefault(): void
	{
		$this->template->animals = $this->dogs;
	}
PHP);
		$this->project->write(
			'src/templates/Home/default.latte',
			"{varType list<Cat> \$animals}\n{foreach \$animals as \$animal}{\$animal->meow()}{/foreach}\n",
		);

		self::assertSame(
			[
				'templates/Home/default.latte:1 renderTypeMismatch Variable $animals (list<Cat>) does not accept list<Dog>. | It gets list<Dog> from `$this->template->animals = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
			],
			$this->analyse(),
		);
	}

	public function testAnElementWrittenIntoAnArrayLeavesItsTypeOpen(): void
	{
		$this->presenter('Home', <<<'PHP'
	public function renderDefault(): void
	{
		$this->template->names = [];
		$this->template->names[] = 'x';
		$this->template->text = [];
		$this->template->text[] = 'x';
	}
PHP);
		$this->project->write(
			'src/templates/Home/default.latte',
			"{varType non-empty-list<string> \$names}\n{varType string \$text}\n",
		);

		self::assertSame(
			[
				'templates/Home/default.latte:2 renderTypeMismatch Variable $text (string) does not accept array. | It gets array from `$this->template->text = …` in HomePresenter::renderDefault() (src/HomePresenter.php).',
			],
			$this->analyse(),
		);
	}

	private function presenter(string $name, string $body, string $modifier = 'final '): void
	{
		$this->project->write('src/' . $name . 'Presenter.php', <<<PHP
<?php declare(strict_types = 1);

/**
 * @property-read Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template
 */
{$modifier}class {$name}Presenter extends Nette\\Application\\UI\\Presenter
{

{$body}

}

PHP);
	}

	/**
	 * @param array<string, mixed> $parameters
	 * @return list<string> the findings about types and forms, of the library and of what a declared variable is used as
	 */
	private function analyse(array $parameters = []): array
	{
		$result = $this->project->analyse(
			array_replace_recursive(ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'level' => 8,
				'fileExtensions' => ['php', 'latte'],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => ['enabled' => true, 'storePath' => $this->project->path('discovery')],
							'templateFactoryContainerLoader' => $this->project->path('mapping-loader.php'),
						],
					],
				],
			], $parameters),
			['src'],
		);
		self::assertSame([], $result['errors'], $result['stderr']);

		$findings = [];
		foreach ($result['messages'] as $message) {
			$identifier = (string) $message['identifier'];
			if (
				strncmp($identifier, 'shipmonk.', 9) === 0
				|| strncmp($identifier, 'missingType.', 12) === 0
				|| strncmp($identifier, 'property.', 9) === 0
				|| $identifier === 'nullCoalesce.variable'
				|| $identifier === 'phpDoc.parseError'
				|| $identifier === 'orisai.nette.containerLoader.missingService'
			) {
				continue;
			}

			$tip = $this->project->tipOf($message['file'], $message['line'], $message['message']);
			$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':' . $message['line']
				. ' ' . preg_replace('~^orisai\.nette\.(latte\.)?~', '', $identifier) . ' ' . $message['message']
				. ($tip === null || strpos($tip, 'Generated by') === 0 ? '' : ' | ' . $tip);
		}

		sort($findings);

		return $findings;
	}

}
