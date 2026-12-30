<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference;

use Nette\Neon\Entity;
use Nette\Neon\Neon;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use function array_filter;
use function array_values;
use function dirname;
use function str_replace;
use function strpos;

/**
 * A read of a form child of a known instance, missing from its shape, is judged at the end of the run by what
 * first-party code may add to that instance.
 */
final class FormInstanceExistenceSpawnTest extends BaseTestCase
{

	private ScratchProject $project;

	protected function setUp(): void
	{
		parent::setUp();
		$this->project = ScratchProject::create('form-instance-existence');
		$this->project->write('src/autoload.php', <<<'PHP'
<?php declare(strict_types = 1);

spl_autoload_register(static function (string $class): void {
	foreach (glob(__DIR__ . '/*.php') as $file) {
		if (basename($file) !== 'autoload.php') {
			require_once $file;
		}
	}
});

PHP);
		$this->project->write('src/ReaderPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;
use Nette\Forms\Controls\TextInput;

final class ReaderPresenter extends Nette\Application\UI\Presenter
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('a');
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function actionDefault(): void
	{
		$this['form']['a']->getName();
		$this['form']['nope']->getName();
		$this['form']['late']->getName();
		$this['form']['filled']->getName();
		$this['form']['dead']->getName();
		$this['form']['other']->getName();
		$this['form']['street']->getName();
		$this['form']['written']->getName();
		$this['form']['gone']->setRequired();
		$this['form']['gone']['inner'];
	}

	public function renderDefault(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/reader.latte');
	}

	public function handleLate(): void
	{
		$this['form']->addText('late');
	}

	public function handleFill(): void
	{
		$this->fill($this['form']);
	}

	public function handleWrite(): void
	{
		$this['form']['written'] = new TextInput();
	}

	public function succeeded(Form $form): void
	{
		$form['a']->getName();
		$form['nope']->getName();
		$form['filled']->getName();
	}

	private function fill(Form $form): void
	{
		$form->addText('filled');
	}

	private function unused(Form $form): void
	{
		$form->addText('dead');
	}

}

PHP);
		$this->project->write('src/OtherPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class OtherPresenter extends Nette\Application\UI\Presenter
{

	protected function createComponentForm(): AddressForm
	{
		$form = new AddressForm();
		$form->addAddress('street');

		return $form;
	}

	public function handleOther(): void
	{
		$this['form']->addText('other');
	}

	public function actionDefault(): void
	{
		$this['form']['street']->getName();
		$this['form']['nope']->getName();
	}

}

PHP);
		$this->project->write('src/AddressForm.php', <<<'PHP'
<?php declare(strict_types = 1);

/** @orisai-nette-component-generic */ class AddressForm extends Nette\Application\UI\Form
{

	public function addAddress(string $name): Nette\Forms\Controls\TextInput
	{
		return $this->addText($name);
	}

}

PHP);
	}

	protected function tearDown(): void
	{
		$this->project->cleanup();
		parent::tearDown();
	}

	public function testEachFormIsJudgedByWhatMayReachIt(): void
	{
		$certain = static fn (string $file, int $line, string $name): string => "$file:$line Form component '$name'"
			. ' does not exist. | ';
		$possibly = static fn (int $line, string $name, string $reasons): string => "ReaderPresenter.php:$line Form"
			. " component '$name' may not exist. | Code outside the method building the form may add it: $reasons. Check"
			. ' it with isset() or getComponent($name, false) first.';
		self::assertSame(
			[
				$certain('OtherPresenter.php', 22, 'nope'),
				$certain('ReaderPresenter.php', 21, 'nope'),
				'ReaderPresenter.php:22 Form component \'late\' may not exist. | The form holds it on some paths only.'
					. ' Check it with isset() or getComponent($name, false) first.',
				$possibly(23, 'filled', 'ReaderPresenter::fill() adds it'),
				$certain('ReaderPresenter.php', 24, 'dead'),
				$certain('ReaderPresenter.php', 25, 'other'),
				$certain('ReaderPresenter.php', 26, 'street'),
				$possibly(27, 'written', 'ReaderPresenter::handleWrite() adds it'),
				$certain('ReaderPresenter.php', 28, 'gone') . 'PHPStan\'s own error on this line, the call of the undefined'
					. ' method Nette\ComponentModel\IComponent::setRequired(), follows from this one: a read of a child no'
					. ' path holds is typed IComponent.',
				$certain('ReaderPresenter.php', 29, 'gone') . 'PHPStan\'s own error on this line, the offset access on'
					. ' Nette\ComponentModel\IComponent, follows from this one: a read of a child no path holds is typed'
					. ' IComponent.',
				$certain('ReaderPresenter.php', 55, 'nope'),
				$possibly(56, 'filled', 'ReaderPresenter::fill() adds it'),
			],
			$this->findings([]),
		);

		// Per class: another presenter's add and a method nothing calls count.
		self::assertSame(
			[
				$certain('ReaderPresenter.php', 21, 'nope'),
				'ReaderPresenter.php:22 Form component \'late\' may not exist. | The form holds it on some paths only.'
					. ' Check it with isset() or getComponent($name, false) first.',
				$possibly(23, 'filled', 'ReaderPresenter::fill() adds it'),
				$possibly(24, 'dead', 'ReaderPresenter::unused() adds it'),
				$possibly(25, 'other', 'OtherPresenter::handleOther() adds it'),
				$certain('ReaderPresenter.php', 26, 'street'),
				$possibly(27, 'written', 'ReaderPresenter::handleWrite() adds it'),
				$certain('ReaderPresenter.php', 28, 'gone') . 'PHPStan\'s own error on this line, the call of the undefined'
					. ' method Nette\ComponentModel\IComponent::setRequired(), follows from this one: a read of a child no'
					. ' path holds is typed IComponent.',
				$certain('ReaderPresenter.php', 29, 'gone') . 'PHPStan\'s own error on this line, the offset access on'
					. ' Nette\ComponentModel\IComponent, follows from this one: a read of a child no path holds is typed'
					. ' IComponent.',
				$certain('ReaderPresenter.php', 55, 'nope'),
				$possibly(56, 'filled', 'ReaderPresenter::fill() adds it'),
			],
			$this->findings([$this->project->path('src/ReaderPresenter.php')]),
		);
	}

	/** The trace knows the classes the factory of the child creates: the form of another subclass gets no add. */
	public function testAnAddToAChildReachesTheFormOfEachClassItMayBe(): void
	{
		$this->project->write('src/ListControl.php', <<<'PHP'
<?php declare(strict_types = 1);

abstract class ListControl extends Nette\Application\UI\Control
{

	abstract protected function createComponentRows(): Nette\Application\UI\Form;

}

PHP);
		foreach (['First', 'Second', 'Third'] as $name) {
			$code = <<<'PHP'
<?php declare(strict_types = 1);

final class FirstControl extends ListControl
{

	public function render(): void
	{
		$this['rows']['either']->getName();
		$this['rows']['removed']->getName();
	}

	protected function createComponentRows(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		$form->addText('removed');

		return $form;
	}

}

PHP;
			$this->project->write(
				'src/' . $name . 'Control.php',
				str_replace('FirstControl', $name . 'Control', $code),
			);
		}

		$this->project->write('src/ListPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ListPresenter extends Nette\Application\UI\Presenter
{

	public function actionDefault(): void
	{
		$this['list']['rows']->addText('either');
		$this['list']['rows']->removeComponent($this['list']['rows']['removed']);
	}

	protected function createComponentList(): ListControl
	{
		return $this->isAjax() ? new FirstControl() : new SecondControl();
	}

}

PHP);
		$possible = " Form component 'either' may not exist. | Code outside the method building the form may add it:"
			. ' ListPresenter::actionDefault() adds it. Check it with isset() or getComponent($name, false) first.';
		self::assertSame(
			[
				'FirstControl.php:8' . $possible,
				'SecondControl.php:8' . $possible,
				'ThirdControl.php:8 Form component \'either\' does not exist. | ',
			],
			array_values(array_filter(
				$this->findings([]),
				static fn (string $finding): bool => strpos($finding, "'either'") !== false
					|| strpos($finding, "'removed'") !== false,
			)),
		);
	}

	/**
	 * The helper's parameter is still the form the handler was registered on, so its read of a name the form lacks is
	 * certain too.
	 */
	public function testAHandlersFailedReadDoesNotHideTheHelpersRead(): void
	{
		$this->project->write('src/HelperControl.php', <<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

final class HelperControl extends Nette\Application\UI\Control
{

	protected function createComponentForm(): Form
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
		self::assertSame(
			[
				"HelperControl.php:19 Form component 'direct' does not exist. | ",
				"HelperControl.php:25 Form component 'helper' does not exist. | ",
			],
			array_values(array_filter(
				$this->findings([]),
				static fn (string $finding): bool => strpos($finding, 'HelperControl.php:') === 0,
			)),
		);
	}

	/** Without a container loader every identifier a first-party `.neon` file spells counts as a called method. */
	public function testAMethodANeonFileNamesIsCalled(): void
	{
		$this->project->write(
			'src/services.neon',
			Neon::encode(['services' => ['reader' => ['setup' => [new Entity('unused', ['@form'])]]]], true),
		);
		$dead = [];
		foreach ($this->findings([]) as $finding) {
			if (strpos($finding, "'dead'") !== false) {
				$dead[] = $finding;
			}
		}

		self::assertSame(
			[
				"ReaderPresenter.php:24 Form component 'dead' may not exist. | Code outside the method building the form may"
					. ' add it: ReaderPresenter::unused() adds it. Check it with isset() or getComponent($name, false) first.',
			],
			$dead,
		);
	}

	/** With a container loader a service's method only its setup calls adds to the form it reaches. */
	public function testAMethodTheCompiledContainerCallsIsCalled(): void
	{
		$this->project->write('src/WiredPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class WiredPresenter extends Nette\Application\UI\Presenter
{

	protected function createComponentForm(): Nette\Application\UI\Form
	{
		$form = new Nette\Application\UI\Form();
		$form->addText('a');

		return $form;
	}

	public function actionDefault(): void
	{
		$this['form']['wired']->getName();
	}

	public function handleFill(): void
	{
		$this->fill($this['form']);
	}

	private function fill(Nette\Application\UI\Form $form): void
	{
		$form->addText('filled');
	}

}

PHP);
		$this->project->write('src/LateFiller.php', <<<'PHP'
<?php declare(strict_types = 1);

final class LateFiller
{

	public function fill(WiredPresenter $presenter): void
	{
		$form = $presenter['form'];
		$form->addText('wired');
	}

}

PHP);
		$wired = static fn (array $findings): array => array_values(array_filter(
			$findings,
			static fn (string $finding): bool => strpos($finding, "'wired'") !== false,
		));
		self::assertSame(
			["WiredPresenter.php:16 Form component 'wired' does not exist. | "],
			$wired($this->findings([])),
		);

		$root = dirname(__DIR__, 4);
		$this->project->write('dic/config.neon', Neon::encode([
			'services' => [
				'wired' => 'WiredPresenter',
				'filler' => ['factory' => 'LateFiller', 'setup' => [new Entity('fill', ['@wired'])]],
			],
		], true));
		$this->project->write(
			'dic/loader.php',
			"<?php declare(strict_types = 1);\n\nrequire_once '" . $root . "/tests/autoload.php';\n"
				. "require_once dirname(__DIR__) . '/src/autoload.php';\n"
				. "\$loader = new Nette\\DI\\ContainerLoader(__DIR__ . '/cache', true);\n"
				. "\$className = \$loader->load(static function (Nette\\DI\\Compiler \$compiler): void {\n"
				. "\t\$compiler->loadConfig(__DIR__ . '/config.neon');\n"
				. "}, ['form-instance-existence']);\n\n"
				. "return ['default' => new \$className([])];\n",
		);
		self::assertSame(
			[
				"WiredPresenter.php:16 Form component 'wired' may not exist. | Code outside the method building the form may"
					. ' add it: LateFiller::fill() adds it. Check it with isset() or getComponent($name, false) first.',
			],
			$wired($this->findings([], false, $this->project->path('dic/loader.php'))),
		);
	}

	/** `{input x}` in `{form form}` of a renderer is judged by what may be added to that renderer's form. */
	public function testATemplateReadIsJudgedByWhatMayReachTheRenderersForm(): void
	{
		$this->project->write(
			'src/reader.latte',
			"{form form}\n{input a}\n{input nope}\n{input filled}\n{input written}\n{input other}\n{/form}\n",
		);
		$findings = [];
		foreach ($this->findings([], true) as $finding) {
			if (strpos($finding, 'reader.latte') === 0) {
				$findings[] = $finding;
			}
		}

		self::assertSame(
			[
				"reader.latte:3 Control 'nope' does not exist on form 'form' (ReaderPresenter).",
				"reader.latte:4 Control 'filled' may not exist on form 'form' (ReaderPresenter).",
				"reader.latte:5 Control 'written' may not exist on form 'form' (ReaderPresenter).",
				"reader.latte:6 Control 'other' does not exist on form 'form' (ReaderPresenter).",
			],
			$findings,
		);
	}

	/**
	 * The call giving another class's untyped parameter the form makes that method's add a reason, in PHP and in a
	 * template; a name nothing adds stays certain.
	 */
	public function testAFormFilledThroughAnUntypedParameterOfAnotherClass(): void
	{
		$presenter = static fn (string $statement): string => <<<PHP
<?php declare(strict_types = 1);

use Nette\Application\UI\Form;

final class FedFormPresenter extends Nette\Application\UI\Presenter
{

	protected function createComponentForm(): Form
	{
		\$form = new Form();
		\$form->addText('a');

		return \$form;
	}

	public function actionDefault(): void
	{
		\$this['form']['fed']->getName();
		\$this['form']['unfed']->getName();
	}

	public function renderDefault(): void
	{
		\$this->getTemplate()->setFile(__DIR__ . '/fed.latte');
	}

	public function handleFill(): void
	{
		$statement
	}

}

PHP;
		$this->project->write('src/fed.latte', "{form form}\n{input fed}\n{input unfed}\n{/form}\n");
		$this->project->write('src/FedFiller.php', <<<'PHP'
<?php declare(strict_types = 1);

final class FedFiller
{

	// @phpstan-ignore missingType.parameter
	public function fill($form): void
	{
		$form->addText('fed');
	}

}

PHP);
		$php = static fn (array $findings): array => array_values(array_filter(
			$findings,
			static fn (string $finding): bool => strpos($finding, 'FedFormPresenter.php') === 0,
		));
		$template = static fn (array $findings): array => array_values(array_filter(
			$findings,
			static fn (string $finding): bool => strpos($finding, 'fed.latte') === 0,
		));
		$certain = [
			"FedFormPresenter.php:18 Form component 'fed' does not exist. | ",
			"FedFormPresenter.php:19 Form component 'unfed' does not exist. | ",
		];
		$this->project->write('src/FedFormPresenter.php', $presenter(''));
		self::assertSame($certain, $php($this->findings([])));
		self::assertSame(
			[
				"fed.latte:2 Control 'fed' does not exist on form 'form' (FedFormPresenter).",
				"fed.latte:3 Control 'unfed' does not exist on form 'form' (FedFormPresenter).",
			],
			$template($this->findings([], true)),
		);

		$this->project->write('src/FedFormPresenter.php', $presenter('(new FedFiller())->fill($this[\'form\']);'));
		$possibly = "FedFormPresenter.php:18 Form component 'fed' may not exist. | Code outside the method building the"
			. ' form may add it: FedFiller::fill() adds it (an untyped parameter given a component in'
			. ' src/FedFormPresenter.php). Check it with isset() or getComponent($name, false) first.';
		self::assertSame([$possibly, $certain[1]], $php($this->findings([])));
		self::assertSame(
			[
				"fed.latte:2 Control 'fed' may not exist on form 'form' (FedFormPresenter).",
				"fed.latte:3 Control 'unfed' does not exist on form 'form' (FedFormPresenter).",
			],
			$template($this->findings([], true)),
		);
	}

	/**
	 * @param list<string> $only
	 * @return list<string>
	 */
	private function findings(array $only, bool $latte = false, ?string $loader = null): array
	{
		$latteParameters = $latte
			? [
				'enabled' => true,
				'discovery' => ['enabled' => true, 'storePath' => $this->project->path('discovery')],
			]
			: [];
		$result = $this->project->analyse(
			ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
				'fileExtensions' => $latte ? ['php', 'latte'] : ['php'],
				'bootstrapFiles' => [
					dirname(__DIR__, 4) . '/tests/autoload.php',
					$this->project->path('src/autoload.php'),
				],
				'excludePaths' => [$this->project->path('src/autoload.php')],
				'projectType' => 'closed',
				'orisai' => [
					'nette' => ['component' => ['scopes' => ['traceOutside' => true]]]
						+ ($latte ? ['latte' => $latteParameters] : [])
						+ ($loader === null ? [] : ['dic' => ['containerLoader' => $loader]]),
				],
			],
			['src'],
			[],
			$only,
		);
		self::assertSame([], $result['errors'], $result['stderr']);
		$findings = [];
		foreach ($result['messages'] as $message) {
			if (strpos($message['message'], "Control '") === 0) {
				$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':'
					. $message['line'] . ' ' . $message['message'];
			} elseif (strpos((string) $message['identifier'], 'orisai.nette.component.') === 0) {
				$findings[] = str_replace($this->project->path('src') . '/', '', $message['file']) . ':'
					. $message['line'] . ' ' . $message['message'] . ' | '
					. $this->project->tipOf($message['file'], $message['line'], $message['message']);
			}
		}

		return $findings;
	}

}
