<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use OriPhpstan\Nette\Latte\Rule\LatteTemplateGraphRule;
use OriPhpstan\Nette\LatteForms\LatteFormsRule;
use OriPhpstan\Trace\Support\RerunValueExtension;
use PHPStan\Analyser\ResultCache\ClassResultCacheValueExtension;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\IsolatedPhpstanConfig;
use function array_diff;
use function array_fill_keys;
use function array_keys;
use function array_merge;
use function array_shift;
use function array_unique;
use function array_values;
use function class_exists;
use function count;
use function dirname;
use function explode;
use function file_get_contents;
use function interface_exists;
use function is_array;
use function ksort;
use function preg_match;
use function print_r;
use function sort;
use function str_replace;
use function strlen;
use function strncmp;
use function substr;
use function unserialize;
use const PREG_OFFSET_CAPTURE;

// A warm run computes nothing and a cold run with the stores kept computes no stored answer (design rulings, "Caching"),
// also for a project whose answers are computed with questions cut: two controls reading each other's form (a cycle),
// rendering templates typed by it, with a handler handing the form to a helper; a handler reading a name its
// form lacks before handing it to a helper reading another one (both certain, typed as PHPStan's error type); a builder whose onSuccess closure reads
// the form's values (the re-entry guard of the closure's form) and fires an event of the control another closure is
// appended to; a template rendering that form; a form built with a replicator, mutated by another class's method, whose
// template reaches its rows by dynamic names and its controls by values and names a control only the outside adds may
// give the form (`{input ghost}`), typed by a template class and rendered standalone too; a read of a child only an add
// through an untyped parameter may give, judged from the collected arguments of the call giving it. Each run is counted in its
// main process: on a warm run every value comes from a store - no template is compiled or scanned for its form macros,
// no first-party add is judged - and two warm runs in a row re-analyse no file. A cold run judges the adds once: the
// judgement is a result of PHPStan's reused collected-data rule, which a run without the result cache does not have. The rules PHPStan runs on every run (RerunValueExtension) reflect only the classes they pair: the form classes
// for LatteFormsRule, the renderers and their template class for LatteTemplateGraphRule, with their ancestors; PHPStan
// parses the file of each of them for the values it keeps of the rule, and nothing else. All of it holds for a project
// and for a library (projectType closed and open), where the template property judge also reads test code, and for the
// component trace a clone of a control reads (ClonedChildren, AttachmentTrace::formsClonedAt()). The clone of a value of a
// final class is judged from the collected removals (TypedCloneJudgementRule), which reflects nothing, so it is neither
// among the rules tracking classes nor counted; its collector runs on re-analysed files only.
final class WarmRunCostSpawnTest extends BaseTestCase
{

	private const CONFIG = __DIR__ . '/computation-count.neon';

	// What every run computes from the stored answers: the form a `{form}` of each template pairs (LatteFormsRule, a
	// CollectedDataNode rule, runs on every run).
	private const EVERY_RUN = ['memo pairing' => 3];

	// What a run without the result cache computes beyond that: the outside adds of `{input ghost}`
	// (ComponentAddsJudgementRule) and those of HelperFormControl's form for the handler's and the helper's read, each
	// pended on the instance (the project's outside add to another class's `form`), and FedPresenter's read of a child
	// only an add through an untyped parameter FedRunner's call gives the presenter may add.
	private const COLD_RUN = ['adds collect' => 4];

	private const RENDERERS = [
		'AssignControl',
		'BannerControl',
		'BellControl',
		'FirstControl',
		'PickControl',
		'RowsControl',
		'SecondControl',
		'RowsTemplate',
		'BannerTemplate',
		'BannerBaseTemplate',
		'BellTemplate',
	];

	/**
	 * @dataProvider provideWorkers
	 */
	public function testAWarmRunComputesNothingAndAColdRunNoStoredAnswer(bool $spawned, string $projectType): void
	{
		$scenario = InvalidationScenario::create(
			dirname(__DIR__, 4),
			'forms-warm-cost',
			static fn (array $paths, string $tmpDir): string => IsolatedPhpstanConfig::create(
				self::CONFIG,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.enabled' => true,
					'orisai.nette.latte.discovery.storePath' => $tmpDir . '/discovery',
					'fileExtensions' => ['php', 'latte'],
					'checkUninitializedProperties' => true,
					'projectType' => $projectType,
					'orisai.trace.testPaths' => [$paths[0] . '/a/tests'],
					'featureToggles.reuseCollectedDataRuleErrors' => true,
					'bootstrapFiles' => [dirname(__DIR__, 4) . '/tests/autoload.php', $paths[0] . '/autoload.php'],
					'excludePaths' => [$paths[0] . '/autoload.php'],
				],
			)->getConfigPath(),
		);
		if ($spawned) {
			$scenario->spawnWorkers();
		}

		try {
			$scenario->write('autoload.php', self::autoload());
			$scenario->write('a/FirstControl.php', self::peer('First', 'Second'));
			$scenario->write('a/First.latte', "{\$count}\n");
			$scenario->write('a/SecondControl.php', self::peer('Second', 'First'));
			$scenario->write('a/Second.latte', "{\$count}\n");
			$scenario->write('a/PickControl.php', self::pick());
			$scenario->write(
				'a/pick.latte',
				"{form pickForm}\n\t<input n:name=\"name\">\n\t<input n:name=\"page\">\n{/form}\n",
			);
			$scenario->write('a/AssignControl.php', self::assign());
			$scenario->write('a/assign.latte', "{form form}\n\t<input n:name=\"project\">\n{/form}\n");
			$scenario->write('a/HostPresenter.php', self::host());
			$scenario->write('a/templates/Host/default.latte', "{control assign}\n");
			$scenario->write('a/RowsControl.php', self::rows());
			$scenario->write('a/RowsTemplate.php', self::rowsTemplate());
			$scenario->write('a/rows.latte', self::rowsLatte());
			$scenario->write('a/RowsPresenter.php', self::rowsPresenter());
			$scenario->write('a/templates/Rows/default.latte', "{control rows}\n");
			$scenario->write('a/RowsRunner.php', self::rowsRunner());
			$scenario->write('a/BannerControl.php', self::banner());
			$scenario->write('a/BannerTemplate.php', self::bannerTemplate());
			$scenario->write('a/BannerBaseTemplate.php', self::bannerBaseTemplate());
			$scenario->write('a/banner.latte', "{\$title}\n");
			$scenario->write('a/BellControl.php', self::bell());
			$scenario->write('a/BellTemplate.php', self::bellTemplate());
			$scenario->write('a/bell.latte', "{\$count}\n");
			$scenario->write('a/HelperControl.php', self::helper());
			$scenario->write('a/HelperFormControl.php', self::helper('HelperFormControl', 'Form'));
			$scenario->write('a/CloneBaseControl.php', self::cloneBase());
			$scenario->write('a/CloneControl.php', self::cloneControl());
			$scenario->write('a/CloneHoldingControl.php', self::cloneHolding());
			$scenario->write('a/CloneNestedControl.php', self::cloneNested());
			$scenario->write('a/CloneGuardedControl.php', self::cloneGuarded());
			$scenario->write('a/CloneConstructingControl.php', self::cloneConstructing());
			$scenario->write('a/CloneConstructedControl.php', self::cloneConstructed());
			$scenario->write('a/CloneTypedControl.php', self::cloneTyped());
			$scenario->write('a/CloneMonitoredControl.php', self::cloneMonitored());
			$scenario->write('a/tests/BannerControlTest.php', self::bannerTest());
			$scenario->write('a/FedPresenter.php', self::fedPresenter());
			$scenario->write('a/FedAttacher.php', self::fedAttacher());
			$scenario->write('a/FedRunner.php', self::fedRunner());

			$runs = [
				'first' => $scenario->pristine(),
				'warm' => $scenario->run(),
				'again' => $scenario->run(),
				'cold' => $scenario->cold(),
			];
			$report = [];
			$findings = [];
			$parsed = [];
			$tracked = [];
			foreach ($runs as $label => $run) {
				[$report[$label], $findings[$label]] = self::counts($run);
				$report[$label]['re-analysed'] = $run->getReanalysedFiles();
				$parsed[$label] = $report[$label]['php parse'] ?? 0;
				unset($report[$label]['php parse']);
				$tracked[$label] = self::trackedClasses($scenario);
			}

			$dump = print_r($report, true) . print_r($parsed, true) . print_r($tracked, true);
			self::assertGreaterThan(0, $report['first']['forms answer'] ?? 0, $dump);
			self::assertSame(1, $report['first']['template properties'] ?? 0, $dump);
			self::assertSame(self::COLD_RUN['adds collect'], $report['first']['adds collect'] ?? 0, $dump);
			self::assertSame(self::EVERY_RUN + ['re-analysed' => 0], $report['warm'], $dump);
			self::assertSame(self::EVERY_RUN + ['re-analysed' => 0], $report['again'], $dump);
			self::assertSame(self::COLD_RUN + self::EVERY_RUN + ['re-analysed' => null], $report['cold'], $dump);
			self::assertSame(array_fill_keys(array_keys($runs), $findings['first']), $findings);
			self::assertContains(
				'a/BannerControl.php:14 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
				. ' BannerTemplate::$subtitle is not assigned on any render path of BannerControl.',
				$findings['first'],
				$dump,
			);
			self::assertContains(
				'a/BellControl.php:21 :: orisai.nette.latte.templatePropertyUninitialized :: Template property'
				. ' BellTemplate::$unread is not assigned on any render path of BellControl.',
				$findings['first'],
				$dump,
			);

			self::assertContains(
				'a/HelperControl.php:19 :: orisai.nette.component.noSuchComponent :: Form component \'direct\' does not'
				. ' exist.',
				$findings['first'],
				$dump,
			);
			self::assertContains(
				'a/HelperControl.php:25 :: orisai.nette.component.noSuchComponent :: Form component \'helper\' does not'
				. ' exist.',
				$findings['first'],
				$dump,
			);
			self::assertContains(
				'a/FedPresenter.php:8 :: orisai.nette.component.possiblyNoSuchComponent :: Component \'fed\' may not'
				. ' exist on FedPresenter.',
				$findings['first'],
				$dump,
			);
			self::assertContains(
				'a/CloneControl.php:10 :: orisai.nette.forms.cloneNotSupported :: Cloning CloneControl throws'
				. ' Nette\NotImplementedException: nette/forms does not support cloning a form or container.',
				$findings['first'],
				$dump,
			);
			self::assertContains(
				'a/CloneNestedControl.php:12 :: orisai.nette.forms.cloneNotSupported :: Cloning CloneNestedControl throws'
				. ' Nette\NotImplementedException: nette/forms does not support cloning a form or container.',
				$findings['first'],
				$dump,
			);
			self::assertContains(
				'a/CloneGuardedControl.php:9 :: orisai.nette.forms.cloneNotSupported :: Cloning CloneGuardedControl'
				. ' throws Nette\NotImplementedException: nette/forms does not support cloning a form or container.',
				$findings['first'],
				$dump,
			);
			self::assertContains(
				'a/CloneConstructedControl.php:12 :: orisai.nette.forms.cloneNotSupported :: Cloning'
				. ' CloneConstructingControl throws Nette\NotImplementedException: nette/forms does not support cloning a'
				. ' form or container.',
				$findings['first'],
				$dump,
			);
			self::assertContains(
				'a/CloneTypedControl.php:10 :: orisai.nette.forms.cloneNotSupported :: Cloning CloneConstructingControl'
				. ' throws Nette\NotImplementedException: nette/forms does not support cloning a form or container.',
				$findings['first'],
				$dump,
			);
			self::assertContains(
				'a/CloneMonitoredControl.php:8 :: orisai.nette.forms.cloneNotSupported :: Cloning CloneMonitoredControl'
				. ' throws Nette\NotImplementedException: nette/forms does not support cloning a form or container.',
				$findings['first'],
				$dump,
			);
			$helperForm = [];
			foreach ($findings['first'] as $finding) {
				if (strncmp($finding, 'a/HelperFormControl.php:', 24) === 0) {
					$helperForm[] = $finding;

					continue;
				}

				self::assertStringNotContainsString('Nette\ComponentModel\IComponent::getValue()', $finding, $dump);
			}

			sort($helperForm);
			self::assertSame([
				'a/HelperFormControl.php:19 :: method.notFound :: Call to an undefined method'
				. ' Nette\ComponentModel\IComponent::getValue().',
				'a/HelperFormControl.php:19 :: orisai.nette.component.noSuchComponent :: Form component \'direct\' does'
				. ' not exist.',
				'a/HelperFormControl.php:25 :: method.notFound :: Call to an undefined method'
				. ' Nette\ComponentModel\IComponent::getValue().',
				'a/HelperFormControl.php:25 :: orisai.nette.component.noSuchComponent :: Form component \'helper\' does'
				. ' not exist.',
			], $helperForm, $dump);

			self::assertSame(
				[LatteFormsRule::class, LatteTemplateGraphRule::class],
				array_keys($tracked['warm']),
				$dump,
			);
			self::assertSame(
				[],
				array_values(
					array_diff($tracked['warm'][LatteFormsRule::class], self::hierarchy(ApplicationForm::class)),
				),
				$dump,
			);
			self::assertSame(
				[],
				array_values(array_diff(
					$tracked['warm'][LatteTemplateGraphRule::class],
					self::RENDERERS,
					self::hierarchy(Control::class),
					self::hierarchy(Template::class),
				)),
				$dump,
			);
			$classes = count(array_unique(array_merge(...array_values($tracked['warm']))));
			self::assertLessThanOrEqual($classes, $parsed['warm'], $dump);
			self::assertLessThanOrEqual($classes, $parsed['again'], $dump);
		} finally {
			$scenario->cleanup();
		}
	}

	/**
	 * @return iterable<string, array{bool, string}>
	 */
	public static function provideWorkers(): iterable
	{
		yield 'forked workers, project' => [false, 'closed'];
		yield 'spawned workers, project' => [true, 'closed'];
		yield 'forked workers, library' => [false, 'open'];
		yield 'spawned workers, library' => [true, 'open'];
	}

	/**
	 * @return array{array<string, int|null>, list<string>}
	 */
	private static function counts(AnalysisRun $run): array
	{
		$counts = [];
		$findings = [];
		foreach (explode("\n", $run->getErrorText()) as $line) {
			if (preg_match(
				'~' . ComputationCountRule::PREFIX . '\|(?<kind>[^|]+)\|(?<count>\d+)~',
				$line,
				$match,
			) === 1) {
				$counts[$match['kind']] = (int) $match['count'];
			} else {
				$findings[] = $line;
			}
		}

		return [$counts, $findings];
	}

	/**
	 * @return array<string, list<string>>
	 */
	private static function trackedClasses(InvalidationScenario $scenario): array
	{
		$cache = (string) file_get_contents($scenario->getTmpDir() . '/resultCache.php');
		if (preg_match('~collectedDataRuleResults (\\d+)\n~', $cache, $match, PREG_OFFSET_CAPTURE) !== 1) {
			return [];
		}

		$results = unserialize(
			substr($cache, $match[0][1] + strlen($match[0][0]), (int) $match[1][0]),
			['allowed_classes' => false],
		);
		$tracked = [];
		foreach (is_array($results) ? $results : [] as $result) {
			$classes = [];
			$rules = [];
			foreach (((array) $result)['valueDependencies'] ?? [] as [$extension, $key]) {
				if (
					// @phpstan-ignore phpstanApi.classConstant
					$extension === ClassResultCacheValueExtension::class
					&& !((interface_exists($key, false) || class_exists($key, false))
						&& (new ReflectionClass($key))->isInternal())
				) {
					$classes[] = $key;
				} elseif ($extension === RerunValueExtension::class) {
					$rules[] = $key;
				}
			}

			foreach ($rules as $rule) {
				$tracked[$rule] = $classes;
			}
		}

		ksort($tracked);

		return $tracked;
	}

	/**
	 * @param class-string $class
	 * @return list<string>
	 */
	private static function hierarchy(string $class): array
	{
		$reflection = new ReflectionClass($class);
		$classes = [$class, ...$reflection->getInterfaceNames()];
		for ($parent = $reflection; $parent !== false; $parent = $parent->getParentClass()) {
			$classes[] = $parent->getName();
			$traits = $parent->getTraits();
			while ($traits !== []) {
				$trait = array_shift($traits);
				$classes[] = $trait->getName();
				$traits = [...$traits, ...array_values($trait->getTraits())];
			}
		}

		return $classes;
	}

	// Test code the template property judge reads in a library (projectType open) and skips in a project: it renders
	// BannerControl, reads a property of its template class and declares an anonymous class, whose name the rich parse
	// leaves uninitialized in a process that did not analyse the file.
	private static function bannerTest(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class BannerControlTest
{

	public function testRender(BannerTemplate $template): string
	{
		$control = new BannerControl();
		$control->render();
		$probe = new class {

			public function name(): string
			{
				return 'probe';
			}

		};

		return $probe->name() . $template->title;
	}

}

PHP;
	}

	// The template class is read at runtime, as {templateType}'s is.
	private static function cloneBase(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

abstract class CloneBaseControl extends Control
{

	protected function createComponentForm(): Form
	{
		return new Form();
	}

}

PHP;
	}

	// A clone in the constructor after the form of the factory in another file was created: certain through the component
	// trace, whose read of the factory's file is a dependency of the clone's file.
	private static function cloneControl(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class CloneControl extends CloneBaseControl
{

	public function __construct()
	{
		$this['form'];

		$copy = clone $this;
	}

}

PHP;
	}

	private static function cloneHolding(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class CloneHoldingControl extends CloneBaseControl
{

}

PHP;
	}

	// A clone in the constructor after the form of a child's factory in other files was created: certain through the
	// component trace reading under the child.
	private static function cloneNested(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class CloneNestedControl extends Control
{

	public function __construct()
	{
		$this['holding']['form'];

		$copy = clone $this;
	}

	protected function createComponentHolding(): CloneHoldingControl
	{
		return new CloneHoldingControl();
	}

}

PHP;
	}

	// A guard reading the child runs the factory in another file: certain through the component trace.
	private static function cloneGuarded(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class CloneGuardedControl extends CloneBaseControl
{

	public function __construct()
	{
		if (isset($this['form'])) {
			$copy = clone $this;
		}
	}

}

PHP;
	}

	private static function cloneConstructing(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class CloneConstructingControl extends Control
{

	public function __construct()
	{
		$this->addComponent(new Form(), 'form');
	}

}

PHP;
	}

	// A clone of an object whose constructor in another file attached a form: certain through the component trace.
	private static function cloneConstructed(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class CloneConstructedControl extends Control
{

	public function copy(): CloneConstructingControl
	{
		$constructed = new CloneConstructingControl();

		return clone $constructed;
	}

}

PHP;
	}

	// A monitor() callback of the form of a factory in another file clones the ancestor it receives: certain from the
	// form's type.
	// A clone of a parameter typed as a final class whose constructor in another file attaches a form: certain through
	// the construction of the class.
	private static function cloneTyped(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

final class CloneTypedControl extends Control
{

	public function copy(CloneConstructingControl $constructed): CloneConstructingControl
	{
		return clone $constructed;
	}

}

PHP;
	}

	private static function cloneMonitored(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class CloneMonitoredControl extends CloneBaseControl
{

	public function watch(): void
	{
		$this['form']->monitor(self::class, fn (self $control): self => clone $control);
	}

}

PHP;
	}

	// An add through an untyped parameter of a method showing no component, which FedRunner's call gives the presenter:
	// judged at the end of the run from the collected arguments.
	private static function fedPresenter(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class FedPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['fed']->getName();
	}

}

PHP;
	}

	private static function fedAttacher(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class FedAttacher
{

	private Nette\Application\UI\Control $child;

	public function __construct(Nette\Application\UI\Control $child)
	{
		$this->child = $child;
	}

	// @phpstan-ignore missingType.parameter
	public function attach($parent): void
	{
		$parent['fed'] = $this->child;
	}

}

PHP;
	}

	private static function fedRunner(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class FedRunner
{

	public function run(FedPresenter $presenter, FedAttacher $attacher): void
	{
		$attacher->attach($presenter);
	}

}

PHP;
	}

	private static function autoload(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	if (is_file(__DIR__ . '/a/' . $class . '.php')) {
		require_once __DIR__ . '/a/' . $class . '.php';
	}
});

PHP;
	}

	// A handler reading a name its form lacks, then handing the form to a helper reading another one: both certain, each
	// read typed as PHPStan's error type. Named `form` (HelperFormControl), RowsPresenter's add to a `form` of another
	// class pends both on the instance, the same tier: certain at the end of the run, PHPStan's follow-up beside.
	private static function helper(string $class = 'HelperControl', string $factory = 'Entry'): string
	{
		return str_replace(['HelperControl', 'createComponentEntry'], [$class, 'createComponent' . $factory], <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

final class HelperControl extends Nette\Application\UI\Control
{

	protected function createComponentEntry(): Form
	{
		$form = new Form();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function succeeded(Form $form): void
	{
		$form['direct']->getValue();
		$this->store($form);
	}

	private function store(Form $form): void
	{
		$form['helper']->getValue();
	}

}

PHP);
	}

	private static function peer(string $own, string $other): string
	{
		return str_replace(['Own', 'Other'], [$own, $other], <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class OwnControl extends Control
{

	protected function createComponentPeer(): OtherControl
	{
		return new OtherControl();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addInteger('count')->setRequired();
		$form->addText('copy')->setDefaultValue($this['peer']['form']['count']->getValue());
		$form->onSuccess[] = [$this, 'saved'];

		return $form;
	}

	public function render(): void
	{
		$this->template->count = $this['peer']['form']['count']->getValue();
		$this->template->render(__DIR__ . '/Own.latte');
	}

	public function saved(Form $form): void
	{
		$this->store($form);
	}

	private function store(Form $form): void
	{
		$values = $form->getValues();
		$values->count;
	}

}

PHP);
	}

	private static function pick(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class PickControl extends Control
{

	/** @var int */
	private $page = 1;

	public function handleLoad(int $p): void
	{
		$this->page = $p;
		$this['pickForm']->setDefaults(['page' => $p]);
	}

	protected function createComponentPickForm(): Form
	{
		$form = new Form();
		$form->addText('name')->setRequired();
		$form->addHidden('page', $this->page);
		$form->onSuccess[] = function (Form $form): void {
			$values = $form->getValues();
			$this->page = (int) $values->page;
		};

		return $form;
	}

	public function render(): void
	{
		$this->template->render(__DIR__ . '/pick.latte');
	}

}

PHP;
	}

	private static function assign(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;

final class AssignControl extends Control
{

	/** @var array<callable(Form): void> */
	public array $onAfterSuccess = [];

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addHidden('id');
		$form->addSelect('project', 'Project', [1 => 'One'])->setRequired();
		$form->addSubmit('send');
		$form->onSuccess[] = function (Form $form): void {
			$values = $form->getValues();
			$values->project;
			$this->onAfterSuccess($form);
		};

		return $form;
	}

	public function render(): void
	{
		$this->template->render(__DIR__ . '/assign.latte');
	}

}

PHP;
	}

	private static function host(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class HostPresenter extends Presenter
{

	public ?string $picked = null;

	protected function createComponentAssign(): AssignControl
	{
		$control = new AssignControl();
		$control->onAfterSuccess[] = function (Form $form): void {
			$this->picked = (string) $form->getValues()->id;
		};
		$control->onAfterSuccess[] = [$this, 'assigned'];

		return $control;
	}

	public function assigned(Form $form): void
	{
		$this->remember($form);
	}

	private function remember(Form $form): void
	{
		$this->picked = (string) $form->getValues()->project;
	}

}

PHP;
	}

	private static function rows(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

/**
 * @property-read RowsTemplate $template
 */
final class RowsControl extends Control
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('title');
		$form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
			$row->addSubmit('remove');
		})->addSubmit('add');
		$form->addSubmit('send');

		return $form;
	}

	public function render(): void
	{
		$this->template->heading = 'Rows';
		$this->template->render(__DIR__ . '/rows.latte');
	}

}

PHP;
	}

	private static function rowsTemplate(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Bridges\ApplicationLatte\Template;

final class RowsTemplate extends Template
{

	public string $heading;

}

PHP;
	}

	private static function rowsLatte(): string
	{
		return <<<'LATTE'
<h1>{$heading}</h1>
{form form}
	{input title}
	{input ghost}
	{input $form['title']}
	{label $form['title'] /}
	{foreach $form['rows']->getContainers() as $id => $row}
		{formContainer rows-{$id}}
			{input name}
			{label name /}
			{input remove}
		{/formContainer}
		{input $row['name']}
		{label $row['name'] /}
	{/foreach}
	{input rows-add}
	{input send}
{/form}

LATTE;
	}

	private static function rowsPresenter(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Presenter;

final class RowsPresenter extends Presenter
{

	protected function createComponentRows(): RowsControl
	{
		return new RowsControl();
	}

	public function extendRows(RowsControl $control): void
	{
		$control['form']->addHidden('late');
	}

}

PHP;
	}

	private static function rowsRunner(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class RowsRunner
{

	public function run(): void
	{
		$control = new RowsControl();
		$control->render();
	}

}

PHP;
	}


	// A template property no render assigns, reported at the render call (TemplatePropertyJudge).
	private static function banner(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;

/**
 * @property-read BannerTemplate $template
 */
final class BannerControl extends Control
{

	public function render(): void
	{
		$this->template->title = 'Banner';
		$this->template->render(__DIR__ . '/banner.latte');
	}

}

PHP;
	}

	private static function bannerTemplate(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class BannerTemplate extends BannerBaseTemplate
{

	public ?string $subtitle;

}

PHP;
	}

	// A property of a base template class, judged for the concrete class extending it.
	private static function bannerBaseTemplate(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Bridges\ApplicationLatte\Template;

abstract class BannerBaseTemplate extends Template
{

	public string $title;

}

PHP;
	}

	// A template created at a site through the template factory, rendered without one of its properties.
	private static function bell(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\TemplateFactory;

final class BellControl extends Control
{

	private TemplateFactory $factory;

	public function __construct(TemplateFactory $factory)
	{
		$this->factory = $factory;
	}

	public function render(): void
	{
		/** @var BellTemplate $template */
		$template = $this->factory->createTemplate($this, BellTemplate::class);
		$template->count = 1;
		$template->render(__DIR__ . '/bell.latte');
	}

}

PHP;
	}

	private static function bellTemplate(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Bridges\ApplicationLatte\Template;

final class BellTemplate extends Template
{

	public int $count;

	public int $unread;

}

PHP;
	}

}
