<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\TemplateProperties;

use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_filter;
use function dirname;
use function explode;
use function implode;
use function str_replace;
use function strpos;

/**
 * A template variable the render path does not assign may be given to the template by something else: the template
 * class Nette picks by its naming convention, a handler of an event Nette fires before the render.
 */
final class VariablesOutsideTheRenderSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/template-properties.neon';

	private const HEAD = "<?php declare(strict_types = 1);\n\nuse Nette\\Application\\UI\\Control;\n"
		. "use Nette\\Application\\UI\\Presenter;\nuse Nette\\Bridges\\ApplicationLatte\\Template;\n\n";

	public function testTheTemplateClassOfNettesNamingConventionDeclaresVariables(): void
	{
		$this->assertErrors(
			[
				'ConventionControl.php' => <<<'PHP'
final class ConventionControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/convention.latte');
	}

}
PHP,
				'ConventionTemplate.php' => <<<'PHP'
final class ConventionTemplate extends Template
{

	public int $count = 1;

	public string $heading;

}
PHP,
				'UnpairedControl.php' => <<<'PHP'
final class UnpairedControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/unpaired.latte');
	}

}
PHP,
				'HostPresenter.php' => <<<'PHP'
final class HostPresenter extends Presenter
{

	protected function createComponentConvention(): ConventionControl
	{
		return new ConventionControl();
	}

	protected function createComponentUnpaired(): UnpairedControl
	{
		return new UnpairedControl();
	}

}
PHP,
			],
			[
				'convention.latte' => "{\$count + 1}\n{\$heading|upper}\n{\$nope}\n",
				'unpaired.latte' => "{\$count}\n",
			],
			[
				'ConventionControl.php:12 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' ConventionTemplate::$heading is not assigned on any render path of ConventionControl.',
				'convention.latte:3 :: variable.undefined :: Undefined variable: $nope',
				'unpaired.latte:1 :: variable.undefined :: Undefined variable: $count',
			],
			[
				'UnpairedTemplate.php' => "final class UnpairedTemplate extends Template\n{\n\n\tpublic int \$count = 1;\n\n}",
			],
			[
				'ConventionControl.php:12 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
					. ' ConventionTemplate::$heading is not assigned on any render path of ConventionControl.',
				'convention.latte:3 :: variable.undefined :: Undefined variable: $nope',
			],
		);
	}

	public function testWhatAHandlerNetteFiresBeforeTheRenderAssignsIsDefined(): void
	{
		$this->assertErrors(
			[
				'AnchoredControl.php' => <<<'PHP'
final class AnchoredControl extends Control
{

	public function __construct()
	{
		$this->onAnchor[] = function (): void {
			$this->template->fromHandler = 1;
		};
	}

	public function render(): void
	{
		$this->template->render(__DIR__ . '/anchored.latte');
	}

}
PHP,
				'EventsPresenter.php' => <<<'PHP'
final class EventsPresenter extends Presenter
{

	public function __construct()
	{
		parent::__construct();
		$this->onStartup[] = function (): void {
			$this->template->fromStartup = 1;
		};
		$this->onRender[] = function (): void {
			$this->template->fromRender = 1;
		};
		$this->onShutdown[] = function (): void {
			$this->template->fromShutdown = 1;
		};
	}

	public function renderDefault(): void
	{
		$this->template->setFile(__DIR__ . '/events.latte');
	}

	protected function createComponentAnchored(): AnchoredControl
	{
		return new AnchoredControl();
	}

}
PHP,
			],
			[
				'anchored.latte' => "{\$fromHandler + 1}\n",
				'events.latte' => "{\$fromStartup + 1}{\$fromRender + 1}\n{\$fromShutdown}\n",
			],
			[
				'anchored.latte:1 :: variable.undefined :: Variable $fromHandler might not be'
					. ' defined. | AnchoredControl::render() assigns it only in a handler of AnchoredControl::onAnchor(),'
					. ' which the event may not run.',
				'events.latte:1 :: variable.undefined :: Variable $fromRender might not be'
					. " defined. | Action 'default' of EventsPresenter assigns it only in a handler of"
					. ' EventsPresenter::onRender(), which the event may not run.',
				'events.latte:1 :: variable.undefined :: Variable $fromStartup might not be'
					. " defined. | Action 'default' of EventsPresenter assigns it only in a handler of"
					. ' EventsPresenter::onStartup(), which the event may not run.',
				'events.latte:2 :: variable.undefined :: Variable $fromShutdown might not be'
					. " defined. | Action 'default' of EventsPresenter assigns it only in a handler of"
					. ' EventsPresenter::onShutdown(), which the event may not run.',
			],
		);
	}

	public function testAWriteOnTheTemplateOfAControlFromOutsideItsRenderPathsIsPossiblyDefined(): void
	{
		$this->assertErrors(
			[
				'ChildControl.php' => <<<'PHP'
final class ChildControl extends Control
{

	public function render(): void
	{
		$this->template->both = 1;
		$this->template->render(__DIR__ . '/child.latte');
	}

}
PHP,
				'TypoControl.php' => <<<'PHP'
final class TypoControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/typo.latte');
	}

}
PHP,
				'SiblingControl.php' => <<<'PHP'
final class SiblingControl extends Control
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/sibling.latte');
	}

}
PHP,
				'BaseCardControl.php' => <<<'PHP'
abstract class BaseCardControl extends Control
{

}
PHP,
				'CardControl.php' => <<<'PHP'
final class CardControl extends BaseCardControl
{

	public function render(): void
	{
		$this->template->render(__DIR__ . '/card.latte');
	}

}
PHP,
				'CardDecorator.php' => <<<'PHP'
final class CardDecorator
{

	/**
	 * @param mixed $any
	 */
	public function decorate(BaseCardControl $card, $any): void
	{
		$card->template->decorated = 1;
		$any->template->fromAnything = 1;
	}

}
PHP,
				'HostPresenter.php' => <<<'PHP'
final class HostPresenter extends Presenter
{

	public function renderDefault(): void
	{
		$this->template->fromOwn = 1;
		$this->template->setFile(__DIR__ . '/host.latte');
	}

	protected function createComponentChild(): ChildControl
	{
		$child = new ChildControl();
		$this->addComponent($child, 'child');
		$child->template->fromFactory = 1;
		$child->template->both = 'x';

		return $child;
	}

	protected function createComponentTypo(): TypoControl
	{
		$typo = new TypoControl();
		$typo->template->other = 1;

		return $typo;
	}

	protected function createComponentSibling(): SiblingControl
	{
		$sibling = new SiblingControl();
		$sibling->template->onSibling = 1;

		return $sibling;
	}

}
PHP,
			],
			[
				'child.latte' => "{\$fromFactory + 1}\n{\$typo}\n{\$fromOwn}\n{\$onSibling}\n{\$both + 1}\n",
				'typo.latte' => "{\$tpyo}\n",
				'sibling.latte' => "{\$onSibling + 1}\n",
				'host.latte' => "{\$fromOwn + 1}\n",
				'card.latte' => "{\$decorated + 1}\n{\$fromAnything}\n",
			],
			[
				'card.latte:1 :: variable.undefined :: Variable $decorated might not be defined.'
					. ' | It is assigned on a template of BaseCardControl in {dir}/CardDecorator.php, outside the render'
					. ' paths the analysis follows.',
				'card.latte:2 :: variable.undefined :: Variable $fromAnything might not be defined.'
					. ' | It is assigned on a template of an object of no known class in {dir}/CardDecorator.php, outside'
					. ' the render paths the analysis follows.',
				'child.latte:1 :: variable.undefined :: Variable $fromFactory might not be'
					. ' defined. | It is assigned on a template of ChildControl in {dir}/HostPresenter.php, outside the'
					. ' render paths the analysis follows.',
				'child.latte:2 :: variable.undefined :: Undefined variable: $typo',
				'child.latte:3 :: variable.undefined :: Undefined variable: $fromOwn',
				'child.latte:4 :: variable.undefined :: Undefined variable: $onSibling',
				'sibling.latte:1 :: variable.undefined :: Variable $onSibling might not be'
					. ' defined. | It is assigned on a template of SiblingControl in {dir}/HostPresenter.php, outside the'
					. ' render paths the analysis follows.',
				'typo.latte:1 :: variable.undefined :: Undefined variable: $tpyo',
			],
		);
	}

	public function testAWriteReachingATemplateThroughAMemberOfTheClassOrAParameterIsPossiblyDefined(): void
	{
		$control = static fn (string $name): string => 'final class ' . $name . "Control extends Control\n{\n\n"
			. "	public function render(): void\n	{\n		\$this->template->render(__DIR__ . '/" . $name . ".latte');\n	}\n\n}";
		$variables = '{$inherited}' . "\n" . '{$undeclared}' . "\n" . '{$method}' . "\n" . '{$filled}' . "\n" . '{$inner}'
			. "\n" . '{$unfilled}' . "\n" . '{$element}' . "\n" . '{$nope}' . "\n";
		$possible = static fn (string $template, int $line, string $variable, string $owner, string $site): string => $template
			. '.latte:' . $line . ' :: variable.undefined :: Variable $' . $variable . ' might not be defined. | It is'
			. ' assigned on a template of ' . $owner . ' in {dir}/' . $site . ', outside the render paths the analysis'
			. ' follows.';
		$undefined = static fn (string $template, int $line, string $variable): string => $template . '.latte:' . $line
			. ' :: variable.undefined :: Undefined variable: $' . $variable;

		$this->assertErrors(
			[
				'FirstControl.php' => $control('First'),
				'SecondControl.php' => $control('Second'),
				'BasePresenter.php' => <<<'PHP'
abstract class BasePresenter extends Presenter
{

	protected function createComponentFirst(): FirstControl
	{
		return new FirstControl();
	}

	protected function getFirst(): FirstControl
	{
		return $this->getComponent('first');
	}

}
PHP,
				'Filler.php' => <<<'PHP'
final class Filler
{

	public function fill(Template $template): void
	{
		$template->filled = 1;
		$this->fillInner($template);
	}

	/**
	 * @param mixed $any
	 */
	private function fillInner($any): void
	{
		$any->inner = 1;
	}

	public function fillAnother(Template $template): void
	{
		$template->unfilled = 1;
	}

}
PHP,
				'HostPresenter.php' => <<<'PHP'
final class HostPresenter extends BasePresenter
{

	public function renderDefault(Filler $filler): void
	{
		$this['first']->template->inherited = 1;
		$this['second']->template->undeclared = 1;
		$this->getFirst()->template->method = 1;
		$this['first']->template->element['key'] = 1;
		$filler->fill($this['first']->template);
		$filler->fillAnother($this->template);
		$this->template->setFile(__DIR__ . '/host.latte');
	}

	protected function createComponentSecond()
	{
		return new SecondControl();
	}

}
PHP,
			],
			[
				'First.latte' => $variables,
				'Second.latte' => $variables,
				'host.latte' => "{\$unfilled}\n",
			],
			[
				$possible('First', 1, 'inherited', 'FirstControl', 'HostPresenter.php'),
				$possible('First', 2, 'undeclared', 'an object of no known class', 'HostPresenter.php'),
				$possible('First', 3, 'method', 'FirstControl', 'HostPresenter.php'),
				$possible('First', 4, 'filled', 'FirstControl', 'Filler.php'),
				$possible('First', 5, 'inner', 'FirstControl', 'Filler.php'),
				$undefined('First', 6, 'unfilled'),
				$possible('First', 7, 'element', 'FirstControl', 'HostPresenter.php'),
				$undefined('First', 8, 'nope'),
				'HostPresenter.php:21 :: missingType.return :: Method HostPresenter::createComponentSecond() has no return'
					. ' type specified.',
				$undefined('Second', 1, 'inherited'),
				$possible('Second', 2, 'undeclared', 'an object of no known class', 'HostPresenter.php'),
				$undefined('Second', 3, 'method'),
				$undefined('Second', 4, 'filled'),
				$undefined('Second', 5, 'inner'),
				$undefined('Second', 6, 'unfilled'),
				$undefined('Second', 7, 'element'),
				$undefined('Second', 8, 'nope'),
			],
		);
	}

	public function testAWriteOnAKeptTemplateOrOfAnUnspelledNameIsPossiblyDefined(): void
	{
		$control = static fn (string $name): string => 'final class ' . $name . "Control extends Control\n{\n\n"
			. "	public function render(): void\n	{\n		\$this->template->render(__DIR__ . '/" . $name . ".latte');\n	}\n\n}";
		$possible = static fn (int $line, string $variable, string $site): string => 'Kept.latte:' . $line
			. ' :: variable.undefined :: Variable $' . $variable . ' might not be defined. | It is assigned on a template of'
			. ' KeptControl in {dir}/' . $site . ', outside the render paths the analysis follows.';
		$open = static fn (string $template): string => $template . '.latte:1 :: variable.undefined :: Variable $any might'
			. ' not be defined. | Variables of names the analysis does not know are assigned on a template of ' . $template
			. 'Control in {dir}/HostPresenter.php, so the variables of this template are not known completely.';

		$this->assertErrors(
			[
				'KeptControl.php' => $control('Kept'),
				'NamedControl.php' => $control('Named'),
				'AddedControl.php' => $control('Added'),
				'GivenControl.php' => $control('Given'),
				'Filler.php' => <<<'PHP'
final class Filler
{

	public function fill(Template $template): void
	{
		$template->filled = 1;
	}

}
PHP,
				'HostPresenter.php' => <<<'PHP'
final class HostPresenter extends Presenter
{

	/** @var mixed */
	private $kept;

	/** @var mixed */
	private $own;

	/** @var array<string, mixed> */
	private array $all = [];

	/**
	 * @param array<string, mixed> $values
	 */
	public function renderDefault(Filler $filler, string $name, array $values): void
	{
		$child = new KeptControl();
		$this->kept = $child->template;
		$this->kept->property = 1;
		$filler->fill($this->kept);
		$local = $this->kept;
		$local->local = 1;
		$this->templateOf($child)->returned = 1;
		$this->relayed($child)->relayed = 1;
		$literal = ['t' => $child->template];
		$literal['t']->literal = 1;
		$written = [];
		$written['t'] = $child->template;
		$written['t']->written = 1;
		$this->all['t'] = $child->template;
		$this->all['t']->held = 1;

		$named = new NamedControl();
		$named->template->$name = 1;
		(new AddedControl())->template->add($name, 1);
		(new GivenControl())->template->setParameters($values);

		$this->own = $this->template;
		$this->own->fromOwn = 1;
		$this->own->$name = 1;
		$this->template->setFile(__DIR__ . '/host.latte');
	}

	/**
	 * @return mixed
	 */
	private function templateOf(KeptControl $control)
	{
		return $control->template;
	}

	/**
	 * @return mixed
	 */
	private function relayed(KeptControl $control)
	{
		return $this->templateOf($control);
	}

}
PHP,
			],
			[
				'Kept.latte' => "{\$property}\n{\$filled}\n{\$local}\n{\$returned}\n{\$relayed}\n{\$literal}\n{\$written}\n"
					. "{\$held}\n{\$fromOwn}\n",
				'Named.latte' => "{\$any}\n",
				'Added.latte' => "{\$any}\n",
				'Given.latte' => "{\$any}\n",
				'host.latte' => "\n",
			],
			[
				$open('Added'),
				$open('Given'),
				$possible(1, 'property', 'HostPresenter.php'),
				$possible(2, 'filled', 'Filler.php'),
				$possible(3, 'local', 'HostPresenter.php'),
				$possible(4, 'returned', 'HostPresenter.php'),
				$possible(5, 'relayed', 'HostPresenter.php'),
				$possible(6, 'literal', 'HostPresenter.php'),
				$possible(7, 'written', 'HostPresenter.php'),
				$possible(8, 'held', 'HostPresenter.php'),
				'Kept.latte:9 :: variable.undefined :: Undefined variable: $fromOwn',
				$open('Named'),
			],
		);
	}

	/**
	 * The errors without what nette/application 3.1 reports on its template property, `Template|stdClass`.
	 */
	private static function relevant(string $errors): string
	{
		return implode("\n", array_filter(
			explode("\n", $errors),
			static fn (string $line): bool => strpos($line, ' :: method.nonObject :: ') === false
				&& strpos($line, ' expects Nette\Bridges\ApplicationLatte\Template, ') === false,
		));
	}

	/**
	 * @param array<string, string> $classes
	 * @param array<string, string> $templates
	 * @param list<string> $expected
	 * @param array<string, string> $laterClasses written after the first run
	 * @param list<string> $laterExpected
	 */
	private function assertErrors(
		array $classes,
		array $templates,
		array $expected,
		array $laterClasses = [],
		array $laterExpected = []
	): void
	{
		$root = dirname(__DIR__, 4);
		$scenario = InvalidationScenario::create(
			$root,
			'variables-outside-the-render',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
					'projectType' => 'closed',
					'fileExtensions' => ['php', 'latte'],
					'bootstrapFiles' => [$root . '/tests/autoload.php', $paths[0] . '/autoload.php'],
					'excludePaths' => [$paths[0] . '/autoload.php'],
				],
			)->getConfigPath(),
		);
		try {
			$scenario->write('autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/' . $class . '.php')) {
		require_once __DIR__ . '/' . $class . '.php';
	}
});

PHP);
			foreach ($classes as $file => $body) {
				$scenario->write($file, self::HEAD . $body . "\n");
			}

			foreach ($templates as $file => $contents) {
				$scenario->write($file, $contents);
			}

			$run = $scenario->settle();
			self::assertSame(
				str_replace('{dir}', dirname($scenario->projectRelative('x')), implode("\n", $expected)),
				self::relevant($run->getErrorText()),
			);
			self::assertSame($run->getErrorText(), $scenario->cold()->getErrorText());
			if ($laterClasses === []) {
				return;
			}

			foreach ($laterClasses as $file => $body) {
				$scenario->write($file, self::HEAD . $body . "\n");
			}

			$run = $scenario->settle();
			self::assertSame(implode("\n", $laterExpected), self::relevant($run->getErrorText()));
			self::assertSame($run->getErrorText(), $scenario->cold()->getErrorText());
		} finally {
			$scenario->cleanup();
		}
	}

}
