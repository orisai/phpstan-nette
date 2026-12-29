<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\LatteForms\LatteFormsRule;
use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use function dirname;

/**
 * Matrix group E, the cross-extension rows: a fact of a form builder reaches a .latte file through the discovery
 * store's link on a warm run, over a minimal closed corpus.
 */
final class LatteFormsBridgeInvalidationTest extends LatteInvalidationMatrixCase
{

	private const TEMPLATE = 'bridge-form.latte';

	private const SECOND_TEMPLATE = 'other.latte';

	private const CONTROL_CLASS = 'ScratchBridgeControl';

	private const LINK_CLASS = 'ScratchBridgeLinkControl';

	private const BRIDGE_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	private const BOTH_FIELDS = "\t\t\$form->addText('name');\n\t\t\$form->addText('email');\n";

	private const NAME_FIELD_ONLY = "\t\t\$form->addText('name');\n";

	/**
	 * Scenario 25: a control removed from a builder's method body, exported nodes unchanged, reaches the template on a
	 * warm run and back.
	 */
	public function testControlRemovedFromAFormBuilderBodyReachesTheTemplateWarm(): void
	{
		$this->assertScenario(
			'lf-body-control',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL_CLASS . '.php',
						$this->rendererSource(self::NAME_FIELD_ONLY),
					),
					'expect' => [$this->unknownControl(3, 'email')],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL_CLASS . '.php',
						$this->rendererSource(self::BOTH_FIELDS),
					),
					'expect' => [],
				],
			],
		);
	}

	/** Scenario 26: the same edit in a builder on a base class the renderer only inherits. */
	public function testControlRemovedFromAnInheritedBuilderBodyReachesTheTemplateWarm(): void
	{
		$this->assertScenario(
			'lf-body-inherited',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchBridgeBaseControl.php',
						$this->baseControlSource(self::NAME_FIELD_ONLY),
					),
					'expect' => [$this->unknownControl(3, 'email')],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchBridgeBaseControl.php', $this->baseControlSource(self::BOTH_FIELDS));
				$scenario->write(self::CONTROL_CLASS . '.php', $this->inheritingControlSource());
			},
		);
	}

	/**
	 * Scenario 27: renaming the builder takes `{form simpleGrid}` from a component that is no form to one no
	 * renderer holds and back, warm.
	 */
	public function testRenamingAFormComponentMovesTheUnknownFormFindingWarm(): void
	{
		$this->assertScenario(
			'lf-form-rename',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL_CLASS . '.php',
						$this->rendererSource(self::BOTH_FIELDS, 'createComponentRenamedGrid'),
					),
					'expect' => [$this->missingForm(5, 'simpleGrid')],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL_CLASS . '.php',
						$this->rendererSource(self::BOTH_FIELDS),
					),
					'expect' => [$this->unknownForm(5, 'simpleGrid')],
				],
			],
			fn (InvalidationScenario $scenario) => $scenario->write(self::TEMPLATE, $this->templateWithGridSource()),
			[$this->unknownForm(5, 'simpleGrid')],
		);
	}

	/**
	 * Scenario 28: an edit of the template's own macro with every PHP file unchanged; the reference set is keyed by the
	 * template's content.
	 */
	public function testTemplateMacroEditUpdatesItsOwnFindingsWarm(): void
	{
		$this->assertScenario(
			'lf-template-macro',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::TEMPLATE,
						$this->templateSourceFor('nope'),
					),
					'expect' => [$this->unknownControl(3, 'nope')],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::TEMPLATE,
						$this->templateSourceFor('email'),
					),
					'expect' => [],
				],
			],
		);
	}

	/** Scenario 29: a comment-only edit of the form's file re-analyses that file alone, not the template. */
	public function testCommentOnlyEditToTheFormFileReanalysesNothingButThatFile(): void
	{
		$this->assertScenario(
			'lf-ctl-comment',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL_CLASS . '.php',
						$this->rendererSource(
							self::BOTH_FIELDS,
							'createComponentSimpleGrid',
							"\n// A comment carrying no semantic content whatsoever.\n",
						),
					),
					'expect' => [],
					'maxReanalysed' => 1,
				],
			],
		);
	}

	/**
	 * Scenario 30: re-pointing a renderer's setFile() in a class without a form re-analyses both templates on a warm
	 * run, the cache restored.
	 */
	public function testRepointingARendererLinkReachesTheTemplateWarmWithTheCacheRestored(): void
	{
		$this->assertScenario(
			'lf-link-repoint',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::LINK_CLASS . '.php',
						$this->plainRendererSource(self::LINK_CLASS, self::SECOND_TEMPLATE),
					),
					'expect' => [$this->unknownControl(3, 'email')],
					'maxReanalysed' => 4,
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::LINK_CLASS . '.php',
						$this->plainRendererSource(self::LINK_CLASS, self::TEMPLATE),
					),
					'expect' => [
						$this->possiblyMissingForm(1, 'simpleForm'),
						$this->possiblyUnknownControl(3, 'email', ', ' . self::LINK_CLASS),
					],
				],
			],
			function (InvalidationScenario $scenario): void {
				// The template's own renderer stops building `email`, so what holds the certain finding back
				// in the seeded state is the SECOND link alone: ScratchBridgeLinkControl declares no
				// simpleForm, and a linked renderer whose component does not resolve leaves the form set
				// a subset of what may render this template - the finding is possible only.
				$scenario->write(self::CONTROL_CLASS . '.php', $this->rendererSource(self::NAME_FIELD_ONLY));
				$scenario->write(self::SECOND_TEMPLATE, "<p>other</p>\n");
				// Keeps other.latte linked in every step, so the only thing any step changes is
				// bridge-form.latte's own renderer set.
				$scenario->write(
					'ScratchBridgeOtherRenderer.php',
					$this->plainRendererSource('ScratchBridgeOtherRenderer', self::SECOND_TEMPLATE),
				);
				$scenario->write(
					self::LINK_CLASS . '.php',
					$this->plainRendererSource(self::LINK_CLASS, self::TEMPLATE),
				);
			},
			[
				$this->possiblyMissingForm(1, 'simpleForm'),
				$this->possiblyUnknownControl(3, 'email', ', ' . self::LINK_CLASS),
			],
		);
	}

	/** Scenario 31: scenario 25's edit re-analyses exactly the builder and the one template reading its form. */
	public function testControlRemovedFromABuilderBodyReanalysesOnlyTheBuilderAndItsTemplate(): void
	{
		$this->assertScenario(
			'lf-body-granular',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL_CLASS . '.php',
						$this->rendererSource(self::NAME_FIELD_ONLY),
					),
					'expect' => [$this->unknownControl(3, 'email')],
					'reanalysed' => [self::CONTROL_CLASS . '.php', self::TEMPLATE],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL_CLASS . '.php',
						$this->rendererSource(self::BOTH_FIELDS),
					),
					'expect' => [],
					'reanalysed' => [self::CONTROL_CLASS . '.php', self::TEMPLATE],
				],
			],
		);
	}

	/**
	 * Scenario 32: an add of `ghost` in another file makes the template read possibly missing, its removal certainly,
	 * with only that file analysed again.
	 */
	public function testAnOutsideAddInAnotherFileReachesTheTemplateWarm(): void
	{
		$this->assertScenario(
			'lf-outside-add',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchBridgeGhostAdder.php',
						$this->formAdderSource(),
					),
					'expect' => [
						self::unusedAdder('ScratchBridgeGhostAdder'),
						self::unusedAdder('ScratchBridgeLateAdder'),
						$this->possiblyUnknownControl(3, 'ghost'),
					],
					'reanalysed' => ['ScratchBridgeGhostAdder.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete(
						'ScratchBridgeGhostAdder.php',
					),
					'expect' => [self::unusedAdder('ScratchBridgeLateAdder'), $this->unknownControl(3, 'ghost')],
					'reanalysed' => [],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write(
					'ScratchBridgeLateAdder.php',
					$this->outsideAdderSource('ScratchBridgeLateAdder', 'late'),
				);
				$scenario->write(self::TEMPLATE, $this->templateSourceFor('ghost'));
			},
			[self::unusedAdder('ScratchBridgeLateAdder'), $this->unknownControl(3, 'ghost')],
		);
	}

	/** Scenario 33: a field added in the factory of a form handed to the template reaches the template and back. */
	public function testTheFactoryOfAHandedFormReachesTheTemplateWarm(): void
	{
		$missing = self::TEMPLATE . ':1 :: ' . LatteFormsRule::UNKNOWN_CONTROL_IDENTIFIER
			. " :: Control 'email' does not exist on form '\$form' (" . self::CONTROL_CLASS . ').';
		$this->assertScenario(
			'lf-handed-factory',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchBridgeFactory.php',
						$this->factorySource(self::NAME_FIELD_ONLY),
					),
					'expect' => [$missing],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchBridgeFactory.php',
						$this->factorySource(self::BOTH_FIELDS),
					),
					'expect' => [],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchBridgeFactory.php', $this->factorySource(self::BOTH_FIELDS));
				$scenario->write(self::CONTROL_CLASS . '.php', $this->handingControlSource());
				$scenario->write(self::TEMPLATE, "{form \$form}{input name}{input email}{/form}\n");
			},
		);
	}

	private static function unusedAdder(string $className): string
	{
		return $className . '.php:6 :: shipmonk.deadMethod :: Unused ' . $className . '::__construct';
	}

	protected function newScenario(string $name): InvalidationScenario
	{
		$projectRoot = dirname(__DIR__, 3);

		return InvalidationScenario::create(
			$projectRoot,
			'latte-forms-inval-' . $name,
			static fn (array $paths, string $tmpDir): string => LattePhpstanConfig::create(
				self::BRIDGE_CONFIG_PATH,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.discovery.storePath' => $paths[0] . '/discovery',
					'orisai.nette.component.scopes.traceOutside' => true,
				],
			)->getConfigPath(),
		);
	}

	protected function seed(InvalidationScenario $scenario): void
	{
		$scenario->write('ScratchBridgeForm.php', $this->formClassSource());
		$scenario->write('ScratchBridgeGrid.php', $this->gridClassSource());
		$scenario->write(self::CONTROL_CLASS . '.php', $this->rendererSource(self::BOTH_FIELDS));
		$scenario->write(self::TEMPLATE, $this->templateSourceFor('email'));

		// The template->renderer edge must exist before the first parse, exactly as the
		// pre-analysis index build bakes it in.
		DiscoveryStore::bootstrap(
			$scenario->getSourceDir() . '/discovery',
			[$scenario->projectRelative(self::TEMPLATE)],
		);
	}

	private function unknownControl(int $line, string $control): string
	{
		return self::TEMPLATE . ':' . $line . ' :: ' . LatteFormsRule::UNKNOWN_CONTROL_IDENTIFIER
			. " :: Control '" . $control . "' does not exist on form 'simpleForm' ("
			. self::CONTROL_CLASS . ').';
	}

	private function possiblyUnknownControl(int $line, string $control, string $others = ''): string
	{
		return self::TEMPLATE . ':' . $line . ' :: ' . LatteFormsRule::POSSIBLY_UNKNOWN_CONTROL_IDENTIFIER
			. " :: Control '" . $control . "' may not exist on form 'simpleForm' ("
			. self::CONTROL_CLASS . $others . ').';
	}

	private function missingForm(int $line, string $component): string
	{
		return self::TEMPLATE . ":$line :: orisai.nette.component.noSuchComponent :: Component '$component'"
			. ' does not exist on Nette\Application\UI\Control.';
	}

	private function possiblyMissingForm(int $line, string $component): string
	{
		return self::TEMPLATE . ":$line :: orisai.nette.component.possiblyNoSuchComponent :: Component '$component'"
			. ' may not exist on Nette\Application\UI\Control.';
	}

	private function unknownForm(int $line, string $component): string
	{
		return self::TEMPLATE . ':' . $line . ' :: ' . LatteFormsRule::UNKNOWN_FORM_IDENTIFIER
			. " :: Component '" . $component . "' is not a form (" . self::CONTROL_CLASS . ').';
	}

	private function templateSourceFor(string $secondControl): string
	{
		return "{form simpleForm}\n"
			. "\t<input n:name=\"name\">\n"
			. "\t<input n:name=\"$secondControl\">\n"
			. "{/form}\n";
	}

	private function templateWithGridSource(): string
	{
		return $this->templateSourceFor('email') . "{form simpleGrid}\n{/form}\n";
	}

	private function formClassSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

/** @orisai-nette-component-generic */ final class ScratchBridgeForm extends \Nette\Application\UI\Form
{

}

PHP;
	}

	private function gridClassSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchBridgeGrid extends \Nette\ComponentModel\Container
{

}

PHP;
	}

	private function rendererSource(
		string $formFields,
		string $gridFactory = 'createComponentSimpleGrid',
		string $comment = ''
	): string
	{
		return <<<PHP
<?php declare(strict_types = 1);
$comment
final class ScratchBridgeControl extends \Nette\Application\UI\Control
{

	public function render(): void
	{
		\$this->getTemplate()->setFile(__DIR__ . '/bridge-form.latte');
	}

	public function createComponentSimpleForm(): ScratchBridgeForm
	{
		\$form = new ScratchBridgeForm();
$formFields
		return \$form;
	}

	public function $gridFactory(): ScratchBridgeGrid
	{
		\$grid = new ScratchBridgeGrid();

		return \$grid;
	}

}

PHP;
	}

	private function formAdderSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchBridgeGhostAdder
{

	public function __construct(ScratchBridgeForm $form)
	{
		$form->addText('ghost');
	}

}

PHP;
	}

	private function outsideAdderSource(string $className, string $name): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class $className
{

	public function __construct(ScratchBridgeControl \$control)
	{
		\$control['simpleForm']->addText('$name');
	}

}

PHP;
	}

	/**
	 * A renderer carrying a template link and nothing else, so scenario 30's edit reaches the template through the
	 * discovery records alone.
	 */
	private function plainRendererSource(string $className, string $template): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class $className extends \Nette\Application\UI\Control
{

	public function render(): void
	{
		\$this->getTemplate()->setFile(__DIR__ . '/$template');
	}

}

PHP;
	}

	private function inheritingControlSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchBridgeControl extends ScratchBridgeBaseControl
{

	public function render(): void
	{
		$this->getTemplate()->setFile(__DIR__ . '/bridge-form.latte');
	}

}

PHP;
	}

	private function baseControlSource(string $formFields): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

abstract class ScratchBridgeBaseControl extends \Nette\Application\UI\Control
{

	public function createComponentSimpleForm(): ScratchBridgeForm
	{
		\$form = new ScratchBridgeForm();
$formFields
		return \$form;
	}

}

PHP;
	}

	private function factorySource(string $formFields): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

final class ScratchBridgeFactory
{

	public static function create(): ScratchBridgeForm
	{
		\$form = new ScratchBridgeForm();
$formFields
		return \$form;
	}

}

PHP;
	}

	private function handingControlSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchBridgeControl extends \Nette\Application\UI\Control
{

	public function render(): void
	{
		$template = $this->getTemplate();
		$form = ScratchBridgeFactory::create();
		$template->form = $form;
		$template->setFile(__DIR__ . '/bridge-form.latte');
		$template->render();
	}

}

PHP;
	}

}
