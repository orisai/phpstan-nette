<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use Tests\OriPhpstan\Nette\Toolkit\TemplateDocTypesRule;
use Tests\OriPhpstan\Nette\Toolkit\VendorDirectory;
use function array_keys;
use function array_replace_recursive;
use function dirname;
use function in_array;
use function sort;
use function str_replace;
use function strpos;
use function ucfirst;

/**
 * Variables PHP code assigns before rendering type the template along the lifecycle paths: defined, possibly undefined
 * or undefined.
 */
final class RendererVariablesSpawnTest extends BaseTestCase
{

	private const UNRELATED_IDENTIFIERS = [
		'orisai.nette.containerLoader.missingService',
		'method.dynamicName',
		'deadCode.unreachable',
		'shipmonk.deadMethod',
		'shipmonk.deadProperty.neverRead',
	];

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('renderer-variables');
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
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testDefinednessFollowsTheLifecyclePaths(): void
	{
		$this->project->write('src/Article.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Article
{

	public function getTitle(): string
	{
		return '';
	}

}

PHP);
		$this->project->write('src/ArticlePresenter.php', self::presenter('ArticlePresenter', <<<'PHP'
	public function actionDefault(int $id): void
	{
		$this->template->article = $this->load($id);
		$this->template->count = $id;
		if ($id > 1) {
			$this->template->extra = 'x';
		}
	}

	public function actionEdit(): void
	{
		$this->template->article = new Article();
		$this->setView('default');
	}

	public function handleRefresh(): void
	{
		$this->template->refreshed = true;
	}

	public function renderDefault(): void
	{
		$title = $this->template->article->getTitle();
		$this->template->title = $title;
	}

	private function load(int $id): Article
	{
		return new Article();
	}
PHP));
		$this->project->write('src/templates/Article/default.latte', <<<'LATTE'
{$article->getTitle()}
{$count}
{$count->value}
{$extra}
{ifset $extra}{$extra}{/ifset}
{$count ?? 0}
{$refreshed}
{$title|upper}
{$nobody}
{if $extra === "x"}{$count}{/if}

LATTE);
		$this->project->write('src/templates/@layout.latte', "{\$article->getTitle()}\n{\$title}\n{\$count}\n");

		$witness = "it is assigned when action 'default' of ArticlePresenter renders this template, but not when action 'edit' of ArticlePresenter (view 'default') does.";
		self::assertSame(
			[
				'templates/@layout.latte:3 variable.undefined Variable $count might not be defined. | '
					. ucfirst($witness),
				'templates/Article/default.latte:10 identical.alwaysTrue Strict comparison using === between \'x\' and \'x\' will always evaluate to true.',
				'templates/Article/default.latte:10 variable.undefined Variable $count might not be defined. | ' . ucfirst(
					$witness,
				),
				'templates/Article/default.latte:10 variable.undefined Variable $extra might not be defined. | ' . ucfirst(
					$witness,
				),
				'templates/Article/default.latte:2 variable.undefined Variable $count might not be defined. | ' . ucfirst(
					$witness,
				),
				'templates/Article/default.latte:3 property.nonObject Cannot access property $value on int.',
				'templates/Article/default.latte:3 variable.undefined Variable $count might not be defined. | ' . ucfirst(
					$witness,
				),
				'templates/Article/default.latte:4 variable.undefined Variable $extra might not be defined. | ' . ucfirst(
					$witness,
				),
				'templates/Article/default.latte:7 variable.undefined Variable $refreshed might not be defined. | Action \'default\' of ArticlePresenter assigns it only in the signal handler ArticlePresenter::handleRefresh(), which not every request runs.',
				'templates/Article/default.latte:9 variable.undefined Undefined variable: $nobody',
			],
			$this->analyse(),
		);
	}

	public function testAWrittenActionParameterDecidesNoPath(): void
	{
		$this->project->write('src/ArticlePresenter.php', self::presenter('ArticlePresenter', <<<'PHP'
	public function beforeRender(): void
	{
		if ($this->getParameter('action') === 'detail') {
			$this->template->before = 1;
		}

		$this->params['id'] = 1;
		if ($this->getParameter('action') === 'detail') {
			$this->template->other = 1;
		}

		$this->replace();
		if ($this->getParameter('action') === 'detail') {
			$this->template->after = 1;
		}
	}

	public function renderDefault(): void
	{
	}

	private function replace(): void
	{
		$this->params['action'] = 'detail';
	}
PHP));
		$this->project->write('src/templates/Article/default.latte', "{\$before}\n{\$other}\n{\$after}\n");

		self::assertSame(
			[
				'templates/Article/default.latte:1 variable.undefined Undefined variable: $before',
				'templates/Article/default.latte:2 variable.undefined Undefined variable: $other',
				'templates/Article/default.latte:3 variable.undefined Variable $after might not be defined. | '
					. "Action 'default' of ArticlePresenter assigns it only conditionally in ArticlePresenter::beforeRender().",
			],
			$this->analyse(),
		);
	}

	public function testReadsOfOneVariableOnOneLineReportOnce(): void
	{
		$this->project->write('src/RowControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class RowControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->row = $this->template->other = 1;
		$this->template->render(__DIR__ . '/row.latte');
		$this->template->late = 1;
	}

	public function renderEmpty(bool $some): void
	{
		if ($some) {
			$this->template->some = 1;
		}

		$this->template->render(__DIR__ . '/row.latte');
	}

}

PHP);
		$this->project->write('src/row.latte', <<<'LATTE'
{$row}
{max($row, $row + 1, $row + 2, $row + 3)}
{max($row, $other, $row, $other)}
{$row} {$row}
{max($late, $late)} {$late}
{max($some, $some)} {$some}
{define a}{$row}{/define}{define b}{$row}{/define}
{max($nobody, $nobody)}

LATTE);

		$byRenderer = ' might not be defined. | It is assigned when RowControl::render() renders this template, but not'
			. ' when RowControl::renderEmpty() does.';
		self::assertSame(
			[
				'row.latte:1 variable.undefined Variable $row' . $byRenderer,
				'row.latte:2 variable.undefined Variable $row' . $byRenderer,
				'row.latte:3 variable.undefined Variable $other' . $byRenderer,
				'row.latte:3 variable.undefined Variable $row' . $byRenderer,
				'row.latte:4 variable.undefined Variable $row' . $byRenderer,
				'row.latte:5 variable.undefined Undefined variable: $late | RowControl::render() assigns it only after'
					. ' rendering the template.',
				'row.latte:6 variable.undefined Variable $some might not be defined. | It is assigned when'
					. ' RowControl::renderEmpty() renders this template, but not when RowControl::render() does.',
				'row.latte:7 variable.undefined Variable $row' . $byRenderer,
				'row.latte:8 variable.undefined Undefined variable: $nobody',
				'row.latte:8 variable.undefined Undefined variable: $nobody',
			],
			$this->analyse(),
		);
	}

	public function testControlsAssignmentsParametersAfterTheRenderAndOpenSets(): void
	{
		$this->project->write('src/BoxControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class BoxControl extends Nette\Application\UI\Control
{

	public function render(bool $wide): void
	{
		$this->template->setParameters(['size' => 3]);
		$this->template->add('label', 'x');
		if ($wide) {
			$this->template->wide = true;
		}

		$this->template->render(__DIR__ . '/box.latte', ['shown' => true]);
		$this->template->afterwards = 1;
	}

}

PHP);
		$this->project->write('src/box.latte', <<<'LATTE'
{$size + 1}
{$label|upper}
{$shown ? 1 : 0}
{$wide}
{$afterwards}
{$label->x}

LATTE);

		$this->project->write('src/OpenControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class OpenControl extends Nette\Application\UI\Control
{

	/**
	 * @param array<string, mixed> $values
	 */
	public function render(array $values, string $name): void
	{
		$this->template->known = 1;
		$this->template->$name = 2;
		$this->template->render(__DIR__ . '/open.latte');
	}

}

PHP);
		$this->project->write(
			'src/open.latte',
			"{\$known}\n{\$unknown}\n{ifset \$unknown}x{/ifset}\n{\$other ?? 'x'}\n",
		);
		$this->project->write('src/BagControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\Template $template
 */
final class BagControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->bagged = 1;
		$this->template->render(__DIR__ . '/bag.latte');
	}

}

PHP);
		$this->project->write('src/bag.latte', "{\$bagged->x}\n");

		self::assertSame(
			[
				'bag.latte:1 property.nonObject Cannot access property $x on int.',
				'box.latte:3 ternary.alwaysTrue Ternary operator condition is always true.',
				'box.latte:4 variable.undefined Variable $wide might not be defined. | BoxControl::render() assigns it only conditionally.',
				'box.latte:5 variable.undefined Undefined variable: $afterwards | BoxControl::render() assigns it only after rendering the template.',
				'box.latte:6 property.nonObject Cannot access property $x on string.',
				'open.latte:2 variable.undefined Variable $unknown might not be defined. | Its renderer OpenControl assigns template variables with a dynamic name in OpenControl::render(), so the variables of this template are not known completely.',
			],
			$this->analyse(),
		);
	}

	public function testConditionalFilesTemplateClassesAndIncludes(): void
	{
		$this->project->write('src/FilePresenter.php', self::presenter('FilePresenter', <<<'PHP'
	public function actionDefault(bool $special): void
	{
		if ($special) {
			$this->template->setFile(__DIR__ . '/files/special.latte');
			$this->template->special = 1;
		}

		$this->template->common = 'x';
	}
PHP));
		$this->project->write('src/templates/File/default.latte', "{\$common}\n{\$special}\n");
		$this->project->write('src/files/special.latte', "{\$common}\n{\$special + 1}\n");

		$this->project->write('src/CardTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

final class CardTemplate extends Nette\Bridges\ApplicationLatte\Template
{

	public string $declared;

}

PHP);
		$this->project->write('src/CardControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read CardTemplate $template
 */
final class CardControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->declared = 'x';
		$this->template->assigned = 1;
		$this->template->render(__DIR__ . '/card.latte');
	}

}

PHP);
		$this->project->write('src/card.latte', "{\$declared}\n{\$assigned}\n");
		// The template class is read at runtime, as {templateType}'s is.
		$this->project->write(
			'card-autoload.php',
			"<?php declare(strict_types = 1);\n\nrequire_once __DIR__ . '/src/CardTemplate.php';\n",
		);

		$this->project->write('src/PageControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class PageControl extends Nette\Application\UI\Control
{

	public function render(bool $titled): void
	{
		$this->template->body = 'x';
		if ($titled) {
			$this->template->heading = 'x';
		}

		$this->template->render(__DIR__ . '/page.latte');
	}

	public function renderTyped(): void
	{
		$this->template->body = 'x';
		$this->template->render(__DIR__ . '/typed.latte');
	}

}

PHP);
		$this->project->write('src/page.latte', "{include 'part.latte'}\n{include 'needs.latte'}\n");
		$this->project->write('src/part.latte', "{\$body}\n{\$heading}\n");
		$this->project->write('src/needs.latte', "{varType string \$heading}\n{\$heading}\n");
		$this->project->write(
			'src/typed.latte',
			"{templateType Nette\\Bridges\\ApplicationLatte\\DefaultTemplate}\n{\$flashes|length}\n{\$body}\n",
		);

		self::assertSame(
			[
				'card.latte:2 variable.undefined Undefined variable: $assigned',
				"page.latte:2 orisai.nette.latte.includePossiblyMissingVariable Include target 'src/needs.latte' requires variable"
					. ' $heading (string) that might not be provided. | This include passes it only when it is defined - PageControl::render() assigns it only conditionally, and it has no default.',
				'part.latte:2 variable.undefined Variable $heading might not be defined. | PageControl::render() assigns it only conditionally.',
				'templates/File/default.latte:2 variable.undefined Undefined variable: $special',
				'typed.latte:3 variable.undefined Undefined variable: $body',
			],
			$this->analyse([
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('card-autoload.php'),
				],
			]),
		);
	}

	/**
	 * A layout every presenter's view extends: the analysis stays within a small memory limit and the views' own
	 * variables do not multiply the layout's contexts.
	 */
	public function testASharedLayoutOfManyPresentersAssigningManyVariables(): void
	{
		$this->project->write(
			'src/templates/@layout.latte',
			"{\$title|upper}\n{\$p1v1}\n{\$p2v2 ?? 0}\n{include content}\n",
		);
		for ($presenter = 1; $presenter <= 60; $presenter++) {
			$body = "\tpublic function actionDefault(): void\n\t{\n\t\t\$this->template->title = 'x';\n";
			for ($variable = 1; $variable <= 40; $variable++) {
				$body .= "\t\t\$this->template->p{$presenter}v{$variable} = {$variable};\n";
			}

			$body .= "\t}";
			$this->project->write("src/P{$presenter}Presenter.php", self::presenter("P{$presenter}Presenter", $body));
			$this->project->write(
				"src/templates/P{$presenter}/default.latte",
				"{layout '../@layout.latte'}\n{block content}{\$title}{\$p{$presenter}v1}{/block}\n",
			);
		}

		self::assertSame(
			[
				'templates/@layout.latte:2 variable.undefined Variable $p1v1 might not be defined. | It is assigned when action \'default\' of P1Presenter renders this template, but not when action \'default\' of P10Presenter does.',
			],
			$this->analyse([], ['--memory-limit=512M']),
		);
	}

	/** A variable is certain in a template only when every way rendering it assigns it. */
	public function testEveryWayReachingATemplateDecidesItsDefinedness(): void
	{
		$this->project->write('src/BaseAppPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
abstract class BaseAppPresenter extends Nette\Application\UI\Presenter
{

	private int $level = 1;

	protected function beforeRender(): void
	{
		parent::beforeRender();
		$this->template->hideMenu = true;
		$this->template->level = $this->level;
	}

}

PHP);
		$this->project->write('src/AppPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class AppPresenter extends BaseAppPresenter
{

}

PHP);
		$this->project->write('src/DevPresenter.php', self::presenter('DevPresenter', ''));
		$this->project->write(
			'src/templates/App/default.latte',
			"{layout '../@layout.latte'}\n{block content}{include '../part.latte'}{/block}\n",
		);
		$this->project->write(
			'src/templates/Dev/default.latte',
			"{layout '../@layout.latte'}\n{block content}x{/block}\n",
		);
		$this->project->write(
			'src/templates/@layout.latte',
			"{ifset \$hideMenu}x{/ifset}\n{\$hideMenu ? 1 : 0}\n{ifset \$level}{\$level->x}{/ifset}\n{include content}\n",
		);
		$this->project->write('src/templates/part.latte', "{ifset \$hideMenu}x{/ifset}\n{\$hideMenu ? 1 : 0}\n");
		$this->project->write('src/PartControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class PartControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/templates/part.latte');
	}

}

PHP);

		$this->project->write('src/TwiceControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class TwiceControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/templates/row.latte');
		$this->template->total = 1;
		$this->template->render(__DIR__ . '/templates/table.latte');
	}

}

PHP);
		$this->project->write('src/templates/table.latte', "{include 'row.latte'}\n");
		$this->project->write('src/templates/row.latte', "{\$total}\n");

		$this->project->write('src/MovedPresenter.php', self::presenter('MovedPresenter', <<<'PHP'
	public function actionOld(): void
	{
		$this->setView('new');
	}

	protected function beforeRender(): void
	{
		parent::beforeRender();
		$this->template->tag = 1;
	}
PHP));
		$this->project->write(
			'src/templates/Moved/old.latte',
			"{include '../shared.latte'}\n{include '../lonely.latte'}\n",
		);
		$this->project->write('src/templates/Moved/new.latte', "{include '../shared.latte'}\n");
		$this->project->write('src/templates/shared.latte', "{\$tag->x}\n");
		$this->project->write('src/templates/lonely.latte', "{\$tag}\n");

		$witness = "it is assigned when action 'default' of AppPresenter renders this template, but not when action 'default' of DevPresenter does.";
		self::assertSame(
			[
				'templates/@layout.latte:2 ternary.alwaysTrue Ternary operator condition is always true.',
				'templates/@layout.latte:2 variable.undefined Variable $hideMenu might not be defined. | '
					. ucfirst($witness),
				'templates/@layout.latte:3 property.nonObject Cannot access property $x on int.',
				'templates/lonely.latte:1 variable.undefined Variable $tag might not be defined. | MovedPresenter assigns it only elsewhere, as no lifecycle path of MovedPresenter renders this template.',
				'templates/part.latte:2 ternary.alwaysTrue Ternary operator condition is always true.',
				'templates/part.latte:2 variable.undefined Variable $hideMenu might not be defined. | It is assigned when action \'default\' of AppPresenter renders this template, but not when PartControl::render() does.',
				'templates/row.latte:1 variable.undefined Variable $total might not be defined. | TwiceControl::render() assigns it on some of its renders reaching this template only.',
				'templates/shared.latte:1 property.nonObject Cannot access property $x on int.',
			],
			$this->analyse(),
		);
	}

	/**
	 * Assigned values are typed without a scope: repeated assignments as a union, loop variables, array elements,
	 * arithmetic and class constants.
	 */
	public function testAssignedValuesAreTypedFromTheCode(): void
	{
		$this->project->write('src/Item.php', "<?php declare(strict_types = 1);\n\nfinal class Item\n{\n\n}\n");
		$this->project->write('src/TypedPresenter.php', self::presenter('TypedPresenter', <<<'PHP'
	private const KIND = 'kind';

	public function actionDefault(int $count): void
	{
		$label = 'a';
		if ($count > 1) {
			$label = 'b';
		}

		$last = null;
		foreach ($this->items() as $index => $item) {
			$last = $item;
			$this->template->index = $index;
		}

		$this->template->label = $label;
		$this->template->last = $last;
		$this->template->first = $this->items()[0];
		$this->template->total = $count * 2 + 1;
		$this->template->ratio = $count / 2;
		$this->template->kind = self::KIND;
	}

	/**
	 * @return list<Item>
	 */
	private function items(): array
	{
		return [new Item()];
	}
PHP));
		$this->project->write(
			'src/templates/Typed/default.latte',
			"{\$label->x}\n{\$last->x}\n{\$first->x}\n{\$total->x}\n{\$ratio->x}\n{\$kind->x}\n{\$index->x}\n",
		);

		self::assertSame(
			[
				'templates/Typed/default.latte:1 property.nonObject Cannot access property $x on string.',
				'templates/Typed/default.latte:2 property.nonObject Cannot access property $x on Item|null.',
				'templates/Typed/default.latte:3 property.notFound Access to an undefined property Item::$x.',
				'templates/Typed/default.latte:4 property.nonObject Cannot access property $x on int.',
				'templates/Typed/default.latte:5 property.nonObject Cannot access property $x on float|int.',
				'templates/Typed/default.latte:6 property.nonObject Cannot access property $x on string.',
				'templates/Typed/default.latte:7 property.nonObject Cannot access property $x on int<0, max>.',
				'templates/Typed/default.latte:7 variable.undefined Variable $index might not be defined. | Action \'default\' of TypedPresenter assigns it only conditionally in TypedPresenter::actionDefault().',
			],
			$this->analyse(),
		);
	}

	/**
	 * A service rendering through an engine of its own is an entry: parameters type the template, a partly literal path
	 * links every matching template.
	 */
	public function testServicesRenderingThroughAnEngineAndPathPatterns(): void
	{
		$this->project->write('src/PdfRenderer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PdfRenderer
{

	private Latte\Engine $latte;

	public function __construct(Latte\Engine $latte)
	{
		$this->latte = $latte;
	}

	public function render(string $type, int $version, bool $signed): string
	{
		$engine = new Latte\Engine();
		$engine->addFilter('money', static fn (int $amount): string => (string) $amount);
		$data = ['title' => 'x', 'count' => 1];
		if ($signed) {
			$data['signature'] = 'y';
		}

		$content = $engine->renderToString(__DIR__ . '/pdf/agreement-' . $type . '-' . $version . '.latte', $data);

		return $engine->renderToString(__DIR__ . '/pdf/_layout.latte', $data + ['content' => $content]);
	}

	public function renderContract(string $language): string
	{
		return $this->latte->renderToString($this->contractFile($language), $this->contractData($language));
	}

	/**
	 * @return array{language: string}
	 */
	private function contractData(string $language): array
	{
		return ['language' => $language];
	}

	private function contractFile(string $language): string
	{
		return sprintf('%s/pdf/contract-%s.latte', __DIR__, $language);
	}

}

PHP);
		$this->project->write('src/MailRenderer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class MailRenderer
{

	private Latte\Engine $latte;

	public function __construct(Latte\Engine $latte)
	{
		$this->latte = $latte;
	}

	public function renderMail(string $type, string $language, int $version): string
	{
		return $this->latte->renderToString($this->mailFile($type, $language, $version), ['subject' => 'x']);
	}

	public function renderPage(string $name): string
	{
		return $this->latte->renderToString($this->pageFile($name), ['heading' => 'x']);
	}

	private function mailFile(string $type, string $language, int $version): string
	{
		$path = sprintf('%s/mail/%s-%s-%d.latte', __DIR__, $type, $language, $version);
		if (!file_exists($path)) {
			throw new RuntimeException('Missing template ' . $path);
		}

		return $path;
	}

	private function pageFile(string $name): string
	{
		$file = __DIR__ . '/page/page-' . $name . '.latte';
		if (is_file($file)) {
			return $file;
		} elseif (is_file(__DIR__ . '/page/default.latte')) {
			return __DIR__ . '/page/default.latte';
		}

		throw new RuntimeException('Missing page ' . $name);
	}

}

PHP);
		$this->project->write('src/mail/order-cs-1.latte', "{\$subject->x}\n");
		$this->project->write('src/page/page-about.latte', "{\$heading->x}\n");
		foreach (['agreement-cs-1', 'agreement-sk-2'] as $name) {
			$this->project->write(
				"src/pdf/$name.latte",
				"{\$title|upper}\n{\$count->x}\n{\$signature}\n{=1|money}\n{ifset \$signature}{\$signature}{/ifset}\n",
			);
		}

		$this->project->write('src/pdf/contract-cs.latte', "{\$language->x}\n");
		$this->project->write('src/pdf/_layout.latte', "{\$content|noescape}\n{\$title|upper}\n");
		$this->project->write('src/pdf/unrelated.latte', "{\$title}\n");

		$conditionally = 'PdfRenderer::render() assigns it only conditionally.';
		self::assertSame(
			[
				'mail/order-cs-1.latte:1 property.nonObject Cannot access property $x on string.',
				'page/page-about.latte:1 property.nonObject Cannot access property $x on string.',
				'pdf/agreement-cs-1.latte:2 property.nonObject Cannot access property $x on int.',
				'pdf/agreement-cs-1.latte:3 variable.undefined Variable $signature might not be defined. | ' . $conditionally,
				'pdf/agreement-sk-2.latte:2 property.nonObject Cannot access property $x on int.',
				'pdf/agreement-sk-2.latte:3 variable.undefined Variable $signature might not be defined. | ' . $conditionally,
				'pdf/contract-cs.latte:1 property.nonObject Cannot access property $x on string.',
				'pdf/unrelated.latte:1 orisai.nette.latte.orphanTemplate No analysable render, include or layout path reaches this template file.',
			],
			$this->analyse(),
		);
	}

	/**
	 * A vendor render method of a first-party subclass is followed for what it assigns; nothing inside vendor is
	 * reported.
	 */
	public function testAVendorRenderOfAFirstPartySubclassIsFollowed(): void
	{
		$this->project->write('vendorlike/ReplicaGrid.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class ReplicaGrid extends Nette\Application\UI\Control
{

	protected ?string $templateFile = null;

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->rows = [1, 2];
		$template->columns = $this->getColumns();
		$template->setFile($this->getTemplateFile());
		$template->render();
	}

	/**
	 * @return list<string>
	 */
	public function getColumns(): array
	{
		return [];
	}

	public function getTemplateFile(): string
	{
		return $this->templateFile ?? $this->getOriginalTemplateFile();
	}

	public function getOriginalTemplateFile(): string
	{
		return __DIR__ . '/grid.latte';
	}

}

PHP);
		$this->project->write('src/AppGrid.php', <<<'PHP'
<?php declare(strict_types = 1);

final class AppGrid extends ReplicaGrid
{

	public function getOriginalTemplateFile(): string
	{
		return __DIR__ . '/templates/grid.latte';
	}

}

PHP);
		$this->project->write('src/templates/grid.latte', "{\$columns->x}\n{\$missing}\n");

		$parameters = ['scanDirectories' => [$this->project->path('vendorlike')]];
		$followed = [
			'templates/grid.latte:1 property.nonObject Cannot access property $x on list<string>.',
			'templates/grid.latte:2 variable.undefined Undefined variable: $missing',
		];
		self::assertSame($followed, self::withoutOrphan($this->analyse($parameters)));
	}

	/**
	 * An open variable set turns into possibly undefined exactly what the closed one reports undefined; what the
	 * renderer or the template defines stays defined.
	 */
	public function testAnOpenSetWeakensOnlyWhatTheClosedOneReports(): void
	{
		$this->project->write('src/BlockControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\Template $template
 */
final class BlockControl extends Nette\Application\UI\Control
{

	/** @var mixed */
	private $service;

	/**
	 * @param mixed $service
	 */
	public function __construct($service)
	{
		$this->service = $service;
	}

	public function render(): void
	{
		$this->template->columns = [1, 2];
		$this->template->render(__DIR__ . '/closed.latte');
	}

	public function renderOpen(): void
	{
		$this->template->columns = [1, 2];
		$this->service->decorate($this->template);
		$this->template->render(__DIR__ . '/open.latte');
	}

}

PHP);
		$body = "{foreach \$columns as \$key => \$column}\n{include column-value, column => \$column, key => \$key}\n{include #column-header, column => \$column}\n{/foreach}\n{define column-header}\n{\$column}\n{/define}\n{define column-value}\n{var \$col = 'col-' . \$key}\n{\$column}{\$col}{\$row}\n{/define}\n";
		$this->project->write('src/closed.latte', $body);
		$this->project->write('src/open.latte', $body);
		$open = 'might not be defined. | Its renderer BlockControl hands the template to code the trace does not read in '
			. 'BlockControl::renderOpen(), so the variables of this template are not known completely.';
		self::assertSame(
			[
				'closed.latte:10 variable.undefined Undefined variable: $row',
				'open.latte:10 variable.undefined Variable $row ' . $open,
			],
			self::withoutOrphan($this->analyse()),
		);
	}

	/**
	 * A template handed to code the trace does not read may have any variable afterwards; a vendor body it is handed to
	 * is followed.
	 */
	public function testATemplateHandedToCodeTheTraceDoesNotReadOpensItsVariables(): void
	{
		$this->project->write('vendorlike/Decorator.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Decorator
{

	public function decorate(Nette\Bridges\ApplicationLatte\Template $template): void
	{
		$template->decorated = 1;
	}

}

PHP);
		$this->project->write('src/ShareControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\Template $template
 */
final class ShareControl extends Nette\Application\UI\Control
{

	/** @var mixed */
	private $service;

	/**
	 * @param mixed $service
	 */
	public function __construct($service)
	{
		$this->service = $service;
	}

	public function render(): void
	{
		$this->template->known = 1;
		$this->service->decorate($this->template);
		$this->template->render(__DIR__ . '/shared.latte');
	}

	public function renderFollowed(): void
	{
		(new Decorator())->decorate($this->template);
		$this->template->render(__DIR__ . '/followed.latte');
	}

}

PHP);
		$this->project->write('src/shared.latte', "{\$known}\n{\$elsewhere}\n");
		$this->project->write('src/followed.latte', "{\$decorated}\n{\$missing}\n");

		self::assertSame(
			[
				'followed.latte:2 variable.undefined Undefined variable: $missing',
				'shared.latte:2 variable.undefined Variable $elsewhere might not be defined. | Its renderer ShareControl hands the template to code the trace does not read in ShareControl::render(), so the variables of this template are not known completely.',
			],
			self::withoutOrphan($this->analyse(['scanDirectories' => [$this->project->path('vendorlike')]])),
		);
	}

	/**
	 * A numeric literal type stays a type wherever the variables of renders are joined: layout blocks, differing
	 * literals, include and define arguments.
	 */
	public function testNumericLiteralTypesStayTypesInLayoutBlocksAndIncludes(): void
	{
		$this->project->write('src/PageControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class PageControl extends Nette\Application\UI\Control
{

	public function render(bool $wide): void
	{
		if ($wide) {
			$this->template->count = 15;
		}

		$this->template->total = 7;
		$this->template->render(__DIR__ . '/page.latte');
	}

	public function renderOther(): void
	{
		$this->template->total = 8;
		$this->template->render(__DIR__ . '/page.latte');
	}

}

PHP);
		$this->project->write(
			'src/page.latte',
			"{layout 'layout.latte'}\n{block content}{include 'part.latte', n: 15}{\$total->x}{/block}\n"
				. "{define item}{\$m->x}{/define}\n{block list}{include item, m: 16}{/block}\n",
		);
		$this->project->write('src/layout.latte', "{include #content}\n{block footer}{\$count->x}{/block}\n");
		$this->project->write('src/part.latte', "{\$n->x}\n");

		self::assertSame([
			'layout.latte:2 property.nonObject Cannot access property $x on int.',
			'layout.latte:2 variable.undefined Variable $count might not be defined. | It is assigned when PageControl::render() renders this template, but not when PageControl::renderOther() does.',
			'page.latte:2 property.nonObject Cannot access property $x on int.',
			'page.latte:3 property.nonObject Cannot access property $x on int.',
			'part.latte:1 property.nonObject Cannot access property $x on int.',
		], $this->analyse());
	}

	/** What a closure wired to a component's event writes to the template is a value the template may get. */
	public function testATemplateWriteInAClosureWiredToAComponentEventIsAMaybe(): void
	{
		$this->project->write('src/ReloadGrid.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ReloadGrid extends Nette\Application\UI\Control
{

	/** @var list<callable(): void> */
	public array $onReload = [];

	public function handleReload(): void
	{
		foreach ($this->onReload as $handler) {
			$handler();
		}
	}

}

PHP);
		$this->project->write('src/ProjectPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ProjectPresenter extends Nette\Application\UI\Presenter
{

	public function actionUsers(): void
	{
		$this->getTemplate()->activeTab = 'filtered';
	}

	protected function createComponentUsersGrid(): ReloadGrid
	{
		$grid = new ReloadGrid();
		$grid->onReload[] = function () use ($grid): void {
			$this->getTemplate()->activeTab = 'users';
			$grid->redrawControl();
		};

		return $grid;
	}

}

PHP);
		$this->project->write(
			'src/templates/Project/users.latte',
			"{if \$activeTab === 'filtered'}a{/if}\n{if \$activeTab === 'users'}b{/if}\n",
		);

		self::assertSame([], $this->analyse());
	}

	/** Types joined from several renders, includes and blocks are one normalised union in a stable order. */
	public function testJoinedTypesAreNormalised(): void
	{
		$this->project->write('src/JoinControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class JoinControl extends Nette\Application\UI\Control
{

	public function render(int $count, bool $flag, string $name): void
	{
		$this->template->count = $count;
		$this->template->flag = $flag;
		$this->template->name = $name;
		$this->template->render(__DIR__ . '/join.latte');
	}

	/**
	 * @param non-falsy-string $name
	 */
	public function renderOther(string $name): void
	{
		$this->template->count = 0;
		$this->template->flag = false;
		$this->template->name = $name;
		$this->template->render(__DIR__ . '/join.latte');
	}

	public function renderNone(): void
	{
		$this->template->count = 1;
		$this->template->flag = true;
		$this->template->name = null;
		$this->template->render(__DIR__ . '/join.latte');
	}

}

PHP);
		$this->project->write('src/JoinMailer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class JoinMailer
{

	public function render(JoinControl $control): string
	{
		return (new Latte\Engine())->renderToString(
			__DIR__ . '/join.latte',
			['control' => $control, 'count' => 2, 'flag' => true, 'name' => 'x'],
		);
	}

}

PHP);
		$this->project->write(
			'src/join.latte',
			"{\$count}{\$flag}{\$name}\n{include 'part.latte', n: \$count}{include 'part.latte', n: 0}\n"
				. "{define item}{\$m}{/define}\n{include item, m: \$count}{include item, m: 0}\n",
		);
		$this->project->write('src/part.latte', "{\$n}\n");

		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => [
					'enabled' => true,
					'discovery' => ['enabled' => true, 'storePath' => $this->project->path('discovery')],
				]]],
			],
			['src'],
			['templateDocTypes' => ['class' => TemplateDocTypesRule::class, 'tags' => ['phpstan.rules.rule']]],
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			if ($message['identifier'] === 'test.templateDocType' && strpos($message['message'], '$flashes') !== 0) {
				$file = str_replace($this->project->path('src') . '/', '', $message['file']);
				$findings[$file . ' ' . $message['message']] = true;
			}
		}

		self::assertSame([
			'join.latte $control: Nette\Application\UI\Control',
			'join.latte $count: int',
			'join.latte $flag: bool',
			'join.latte $name: string|null',
			'join.latte $m: mixed',
			'part.latte $control: Nette\Application\UI\Control',
			'part.latte $n: int',
		], array_keys($findings));
	}

	/** A callable array stays callable in the template with PHPStan's bleeding edge, its shape kept sealed. */
	public function testACallableArrayStaysCallableInTheTemplate(): void
	{
		$this->project->write('src/Waiter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Waiter
{

	public function isWaiting(int $id): bool
	{
		return $id > 0;
	}

}

PHP);
		$this->project->write('src/CheckControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class CheckControl extends Nette\Application\UI\Control
{

	public function render(Waiter $waiter): void
	{
		$this->template->check = [$waiter, 'isWaiting'];
		$this->template->render(__DIR__ . '/check.latte');
	}

}

PHP);
		$this->project->write(
			'src/check.latte',
			"{if \$check(1) === true}a{/if}\n{block list|strip}{if \$check(2) === true}b{/if}{/block}\n",
		);
		$root = dirname(__DIR__, 4);
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => ['nette' => ['latte' => [
					'enabled' => true,
					'discovery' => ['enabled' => true, 'storePath' => $this->project->path('discovery')],
				]]],
			],
			['src'],
			[],
			[],
			[$root . '/' . VendorDirectory::name() . '/phpstan/phpstan/conf/bleedingEdge.neon', $this->project->extensionConfig()],
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			if (!in_array($message['identifier'], self::UNRELATED_IDENTIFIERS, true)) {
				$findings[] = $message['message'];
			}
		}

		self::assertSame([], $findings);
	}

	/**
	 * @param list<string> $findings
	 * @return list<string>
	 */
	private static function withoutOrphan(array $findings): array
	{
		$kept = [];
		foreach ($findings as $finding) {
			if (strpos($finding, 'orisai.nette.latte.orphanTemplate') === false) {
				$kept[] = $finding;
			}
		}

		return $kept;
	}

	/** A {default} rewritten for typing reports on its own line; a renderer assigning the variable makes it defined. */
	public function testLocalsBuiltByElementWritesAndDestructuring(): void
	{
		$this->project->write('src/ListControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ListRow
{

	public string $name;

	public function __construct(string $name)
	{
		$this->name = $name;
	}

}

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class ListControl extends Nette\Application\UI\Control
{

	/**
	 * @param list<string> $names
	 * @param array{int, string} $pair
	 */
	public function render(array $names, array $pair, string $text): void
	{
		$rows = [];
		foreach ($names as $name) {
			$rows[] = $row = new ListRow($name);
		}

		$keyed = ['a' => 1];
		$keyed['b'] = 'x';
		$deep = [];
		$deep['a']['b'] = 1;
		[$number, $label] = $pair;
		['k' => $missing] = ['k' => true];
		$chars = $text;
		$chars[0] = 'x';
		$this->template->rows = $rows;
		$this->template->row = $row ?? null;
		$this->template->keyed = $keyed;
		$this->template->deep = $deep;
		$this->template->number = $number;
		$this->template->label = $label;
		$this->template->missing = $missing;
		$this->template->chars = $chars;
		$this->template->render(__DIR__ . '/list.latte');
	}

}

PHP);
		$this->project->write(
			'src/list.latte',
			"{\$rows->x}\n{\$row->x}\n{\$keyed->x}\n{\$deep->x}\n{\$number->x}\n{\$label->x}\n{\$missing->x}\n{\$chars->x}\n",
		);

		self::assertSame(
			[
				'list.latte:1 property.nonObject Cannot access property $x on list<ListRow>.',
				'list.latte:2 property.nonObject Cannot access property $x on ListRow|null.',
				'list.latte:3 property.nonObject Cannot access property $x on array<string, int|string>.',
				'list.latte:4 property.nonObject Cannot access property $x on array<string, array<string, int>>.',
				'list.latte:5 property.nonObject Cannot access property $x on int.',
				'list.latte:6 property.nonObject Cannot access property $x on string.',
				'list.latte:7 property.nonObject Cannot access property $x on true.',
				'list.latte:8 property.nonObject Cannot access property $x on string.',
			],
			$this->analyse(),
		);
	}

	public function testDefaultReportsOnItsOwnLine(): void
	{
		$this->project->write('src/DefaultControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class DefaultControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->given = 1;
		$this->template->render(__DIR__ . '/default.latte');
	}

}

PHP);
		$this->project->write(
			'src/default.latte',
			"x\n{default \$alone = 1}\n{default int \$typed = 1}\n{default \$given = 2}\n{\$alone}{\$typed}{\$given}\n",
		);

		self::assertSame(
			[
				'default.latte:2 nullCoalesce.variable Variable $alone on left side of ??= is never defined.',
				'default.latte:3 nullCoalesce.variable Variable $typed on left side of ??= is never defined.',
				'default.latte:4 nullCoalesce.variable Variable $given on left side of ??= always exists and is not nullable.',
			],
			$this->analyse(),
		);
	}

	public function testAViewDeclaringParametersBelowThePresentersLayout(): void
	{
		$this->project->write('src/ShopPresenter.php', self::presenter('ShopPresenter', <<<'PHP'
	public function renderDefault(): void
	{
		$this->template->o = 'x';
		$this->template->y = 'y';
	}
PHP));
		$this->project->write(
			'src/templates/Shop/default.latte',
			"{parameters string \$y}\n{\$o}\n{\$basePath}\n{\$y}\n{block content}{\$o}{\$y}{/block}\n",
		);
		$this->project->write('src/templates/@layout.latte', "{include content}\n");

		$tip = "The layout 'src/templates/@layout.latte' extends this template on some renders, and then its blocks get"
			. ' only the {parameters}.';
		self::assertSame(
			[
				'templates/Shop/default.latte:2 variable.undefined Undefined variable: $o',
				'templates/Shop/default.latte:3 variable.undefined Undefined variable: $basePath',
				'templates/Shop/default.latte:5 variable.undefined Variable $o might not be defined. | ' . $tip,
			],
			$this->analyse(),
		);
	}

	public function testATemplateRenderedThroughABareEngineGetsNoFactoryVariables(): void
	{
		$this->project->write('src/Mailer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Mailer
{

	/**
	 * @param array<string, mixed> $data
	 */
	public function open(array $data): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/open.latte', $data);
	}

	public function spelled(string $name): string
	{
		return $this->html(['user' => $name]);
	}

	public function shared(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/both.latte', ['title' => 'x']);
	}

	public function passing(): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/union.latte', ['user' => 'u']);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	/**
	 * @param array<string, mixed> $data
	 */
	private function html(array $data): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/spelled.latte', $data);
	}

}

PHP);
		$this->project->write('src/BothControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class BothControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/both.latte');
		$template->render();
	}

	public function renderUnion(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/union.latte');
		$template->render();
	}

}

PHP);
		$this->project->write('src/open.latte', "{\$user->name}\n");
		$this->project->write('src/spelled.latte', "{\$user->name}\n");
		$this->project->write('src/both.latte', "{\$user->name}\n");
		$this->project->write('src/union.latte', "{\$user->name}\n");

		self::assertSame(
			[
				'both.latte:1 property.notFound Access to an undefined property Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Includes\\Fixtures\\App\\FactoryVarsUserReplica::$name.',
				'both.latte:1 variable.undefined Variable $user might not be defined. | Mailer::shared() renders this template through a Latte\Engine without it, and no template factory sets it up there.',
				'open.latte:1 variable.undefined Variable $user might not be defined. | Its renderer Mailer passes template variables in an array it does not spell out in Mailer::open(), so the variables of this template are not known completely.',
				'spelled.latte:1 property.nonObject Cannot access property $name on string.',
				'union.latte:1 property.nonObject Cannot access property $name on string|Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Includes\\Fixtures\\App\\FactoryVarsUserReplica.',
			],
			$this->analyse(['orisai' => ['nette' => ['latte' => [
				'templateFactoryContainerLoader' => __DIR__ . '/../../../Unit/Latte/Includes/Fixtures/factory-vars-wired-container-loader.php',
			]]]]),
		);
	}

	public function testAFactoryVariableAnEngineWayPassesOpenlyOrConditionallyIsPossiblyUndefined(): void
	{
		$this->project->write('src/Mailer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Mailer
{

	/**
	 * @param array<string, mixed> $data
	 */
	public function open(array $data): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/open.latte', $data);
	}

	public function sometimes(bool $signed): string
	{
		$data = ['title' => 'x'];
		if ($signed) {
			$data['user'] = 'u';
		}

		return (new Latte\Engine())->renderToString(__DIR__ . '/sometimes.latte', $data);
	}

}

PHP);
		$this->project->write('src/PageControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class PageControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/open.latte');
		$template->render();
	}

	public function renderSometimes(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/sometimes.latte');
		$template->render();
	}

}

PHP);
		$this->project->write('src/open.latte', "{\$user->name}\n");
		$this->project->write('src/sometimes.latte', "{\$user->name}\n");

		self::assertSame(
			[
				'open.latte:1 variable.undefined Variable $user might not be defined. | Mailer::open() renders this template through a Latte\\Engine with variables it does not spell out.',
				'sometimes.latte:1 property.nonObject Cannot access property $name on string|Tests\\OriPhpstan\\Nette\\Unit\\Latte\\Includes\\Fixtures\\App\\FactoryVarsUserReplica.',
				'sometimes.latte:1 variable.undefined Variable $user might not be defined. | Mailer::sometimes() assigns it only conditionally.',
			],
			$this->analyse(['orisai' => ['nette' => ['latte' => [
				'templateFactoryContainerLoader' => __DIR__ . '/../../../Unit/Latte/Includes/Fixtures/factory-vars-wired-container-loader.php',
			]]]]),
		);
	}

	public function testARendererStoringItselfOrDeclaringATemplateInterfaceLeavesTheVariablesOpen(): void
	{
		$this->project->write('src/StoredControl.php', <<<'PHP'
<?php declare(strict_types = 1);

final class StoredControl extends Nette\Application\UI\Control
{

	/** @var list<object> */
	public static array $registry = [];

	public function render(): void
	{
		self::$registry[] = $this;
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/stored.latte');
		$template->this = 1;
		$template->title = 'x';
		$template->render();
	}

}

PHP);
		$this->project->write('src/PageTemplate.php', <<<'PHP'
<?php declare(strict_types = 1);

interface PageTemplate extends Nette\Application\UI\Template
{

}

PHP);
		$this->project->write('src/UnknownTemplateControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read PageTemplate $template
 */
final class UnknownTemplateControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/unknown.latte');
		$template->render();
	}

}

PHP);
		$this->project->write('src/stored.latte', "{\$title}{\$other}\n");
		$this->project->write('src/unknown.latte', "{\$other}\n");

		self::assertSame(
			[
				'stored.latte:1 variable.undefined Variable $other might not be defined. | Its renderer StoredControl stores itself where the trace does not follow it in StoredControl::render(), so the variables of this template are not known completely.',
				'unknown.latte:1 variable.undefined Variable $other might not be defined. | Its renderer UnknownTemplateControl declares the variables in PageTemplate, a class the analysis does not know while the template is analysed, so the variables of this template are not known completely.',
			],
			$this->analyse(),
		);
	}

	public function testRenderParametersBoundFromTheCallsOfAMethod(): void
	{
		$this->project->write('src/Sheets.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Sheets
{

	public function both(int $id): string
	{
		return $this->html(['id' => $id, 'name' => 'a']) . $this->html(['id' => 'x']);
	}

	public function nested(): string
	{
		return $this->wrap(['id' => 1]);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public function exposed(array $data): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/exposed.latte', $data);
	}

	public function exposedInside(): string
	{
		return $this->exposed(['id' => 1]);
	}

	public function countdown(int $left): string
	{
		return $left > 0 ? $this->countdown($left - 1) : $this->html(['id' => $left, 'name' => 'b']);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function wrap(array $data): string
	{
		return $this->html($data);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function html(array $data): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/sheet.latte', $data);
	}

}

PHP);
		$this->project->write('src/Job.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Job
{

	protected function execute(): string
	{
		return $this->html(['id' => 1]) . $this->listener(['id' => 1]);
	}

	/**
	 * @return callable(array<string, mixed>): string
	 */
	protected function callback(): callable
	{
		return [$this, 'listener'];
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function html(array $data): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/job.latte', $data);
	}

	/**
	 * @param array<string, mixed> $data
	 */
	private function listener(array $data): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/listener.latte', $data);
	}

}

PHP);
		$this->project->write('src/job.latte', "{\$id->x}\n");
		$this->project->write('src/listener.latte', "{\$id->x}\n");
		$this->project->write('src/sheet.latte', "{\$id->x}{\$name->x}\n");
		$this->project->write('src/exposed.latte', "{\$id->x}\n");

		self::assertSame(
			[
				'exposed.latte:1 property.nonObject Cannot access property $x on int.',
				'exposed.latte:1 variable.undefined Variable $id might not be defined. | It is assigned when Sheets::exposedInside() renders this template, but not when Sheets::exposed() does.',
				'job.latte:1 property.nonObject Cannot access property $x on int.',
				'listener.latte:1 property.nonObject Cannot access property $x on int.',
				'listener.latte:1 variable.undefined Variable $id might not be defined. | It is assigned when Job::execute() renders this template, but not when Job::listener() does.',
				'sheet.latte:1 property.nonObject Cannot access property $x on int|string.',
				'sheet.latte:1 property.nonObject Cannot access property $x on string.',
				'sheet.latte:1 variable.undefined Variable $name might not be defined. | It is assigned when Sheets::both() renders this template, but not when Sheets::nested() does.',
			],
			$this->analyse(),
		);
	}

	public function testAMethodNamedByACallableOfALineHoldingAnotherMethodRunsFromOutsideToo(): void
	{
		$this->project->write('src/OneLineJob.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OneLineJob
{

	protected function execute(): string
	{
		return $this->listener(['id' => 1]);
	}

	/** @return callable(array<string, mixed>): string */
	protected function callback(): callable { return [$this, 'listener']; } protected function other(): void {}

	/**
	 * @param array<string, mixed> $data
	 */
	private function listener(array $data): string
	{
		return (new Latte\Engine())->renderToString(__DIR__ . '/listener.latte', $data);
	}

}

PHP);
		$this->project->write('src/listener.latte', "{\$id->x}\n");

		self::assertSame(
			[
				'listener.latte:1 property.nonObject Cannot access property $x on int.',
				'listener.latte:1 variable.undefined Variable $id might not be defined. | It is assigned when OneLineJob::execute() renders this template, but not when OneLineJob::listener() does.',
			],
			$this->analyse(),
		);
	}

	public function testABlockExistenceCheckGuardsTheInclude(): void
	{
		$this->project->write('src/BlockControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class BlockControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/blocks.latte');
	}

}

PHP);
		$latte3 = InstalledVersionsGuard::satisfies('latte/latte', '>=3.0');
		$this->project->write(
			'src/blocks.latte',
			"{ifset #a}{include #a}{/ifset}\n{ifset block b, c}{include block b}{/ifset}\n<div n:ifset=\"#c\">{include #c}</div>\n{ifset #d}{elseifset #e}{include #e}{else}{include #d}{/ifset}\n"
				. ($latte3 ? "{if hasBlock(f)}{include #f}{/if}\n" : "{ifset #f}{include #f}{/ifset}\n")
				. "{include #g}\n",
		);

		self::assertSame(
			[
				"blocks.latte:4 orisai.nette.latte.unknownBlock Block 'd' is not reachable from 'src/blocks.latte'.",
				"blocks.latte:6 orisai.nette.latte.unknownBlock Block 'g' is not reachable from 'src/blocks.latte'.",
			],
			$this->analyse(),
		);
	}

	public function testACallbackTypesTheLocalsItCaptures(): void
	{
		$this->project->write('src/Article.php', <<<'PHP'
<?php declare(strict_types = 1);

final class Article
{

}

PHP);
		$this->project->write('src/FormControl.php', <<<'PHP'
<?php declare(strict_types = 1);

/**
 * @property-read Nette\Bridges\ApplicationLatte\DefaultTemplate $template
 */
final class FormControl extends Nette\Application\UI\Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/form.latte');
	}

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		$article = new Article();
		$label = 'saved';
		$form->onSuccess[] = function () use ($article, $label): void {
			$this->template->saved = $article;
			$this->template->label = $label;
		};
		$form->onError[] = function () use ($label): void {
			$this->template->failed = $label;
		};

		return $form;
	}

}

PHP);
		$this->project->write(
			'src/form.latte',
			"{ifset \$saved}{\$saved->x}{/ifset}{ifset \$label}{\$label->x}{/ifset}\n{ifset \$failed}{\$failed->x}{/ifset}\n",
		);

		self::assertSame(
			[
				'form.latte:1 property.nonObject Cannot access property $x on string.',
				'form.latte:1 property.notFound Access to an undefined property Article::$x.',
				'form.latte:2 property.nonObject Cannot access property $x on string.',
			],
			$this->analyse(),
		);
	}

	private static function presenter(string $class, string $body): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

/**
 * @property-read Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template
 */
final class $class extends Nette\\Application\\UI\\Presenter
{

$body

}

PHP;
	}

	/**
	 * @param array<string, mixed> $parameters
	 * @param list<string> $arguments
	 * @return list<string>
	 */
	private function analyse(array $parameters = [], array $arguments = []): array
	{
		$result = $this->project->analyse(
			array_replace_recursive(ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => ['php', 'latte'],
				'orisai' => [
					'nette' => [
						'latte' => [
							'enabled' => true,
							'discovery' => [
								'enabled' => true,
								'storePath' => $this->project->path('discovery'),
							],
							'templateFactoryContainerLoader' => $this->project->path('mapping-loader.php'),
						],
					],
				],
			], $parameters),
			['src'],
			[],
			$arguments,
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
