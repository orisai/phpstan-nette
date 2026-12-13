<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\LatteForms\LatteFormsRule;
use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use function dirname;

// Matrix group E - the CROSS-EXTENSION rows. Every other group moves a fact inside one extension;
// here the fact starts in a form builder analysed by the Forms extension and has to reach a .latte
// file the Latte extension owns, through the discovery store's link. The bridge adds no invalidation
// machinery of its own, which is exactly why these rows exist: "the aggregate stage inherits it" is
// an assumption until a cold-vs-warm scenario says otherwise, and the body-level edit below is the
// one that was silently stale in all three extensions before the 2026-07-27 invalidation work.
//
// The corpus is deliberately minimal and deliberately CLOSED: the builder adds its controls and
// returns through a local variable, and nothing anywhere reaches into the component from outside its
// builder - the conditions the bridge's certainty gate needs before it will call any name absent. A corpus failing any of them would answer "unresolved" to every question and could never
// tell a stale verdict from a fresh one.
final class LatteFormsBridgeInvalidationTest extends LatteInvalidationMatrixCase
{

	private const TEMPLATE = 'bridge-form.latte';

	private const SECOND_TEMPLATE = 'other.latte';

	private const CONTROL_CLASS = 'ScratchBridgeControl';

	private const LINK_CLASS = 'ScratchBridgeLinkControl';

	private const BRIDGE_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	private const BOTH_FIELDS = "\t\t\$form->addText('name');\n\t\t\$form->addText('email');\n";

	private const NAME_FIELD_ONLY = "\t\t\$form->addText('name');\n";

	// Scenario 25 - THE ROW. A control is removed from a form builder's METHOD BODY: the signature
	// line, the return type and every exported node of ScratchBridgeControl stay byte-identical, so
	// PHPStan's own exported-node propagation reaches no dependent. The finding still has to appear on
	// a WARM run, on a file whose own bytes never moved - and then disappear again when the control
	// comes back.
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

	// Scenario 26 - the same edit two files away and one class up: the builder lives on a base class
	// the renderer only inherits, so the template's verdict depends on a body RenderFactsAssembler and the
	// Forms index reach only after resolving through a file the edit never touches.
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

	// Scenario 27 - the FORM-scope identifier's own row. Renaming the component's builder is what
	// takes `{form simpleGrid}` from "resolved, provably not a form" to "not resolvable at all", and
	// the bridge answers those two states differently on purpose: the first reports, the second is
	// silent (an unresolvable component is a question the analyser could not answer, never a missing
	// component). Both transitions have to happen warm, in both directions.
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
					'expect' => [],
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

	// Scenario 28 - the other side of the join: the TEMPLATE's own macro is edited while every PHP
	// file stays byte-identical. The reference set is per-template and content-addressed, so this row
	// pins that the cache key really is the template's content and not its path.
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

	// Scenario 29 - the INVERSE CONTROL. A comment-only edit to the form's own file must not
	// re-analyse the template: the edited file itself always reanalyses (PHPStan gates that on the
	// content hash), so 1 is the floor and anything above it is the bridge having bought its
	// cross-extension freshness by invalidating coarsely. Without this row every scenario above
	// would still pass under a whole-cache salt, which is the cheapest wrong way to make them pass.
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

	// Scenario 30 - the DISCOVERY-LINK row. This edit re-points a renderer's setFile() in a class
	// carrying no form at all, while the template's own bytes never move and its finding still has to
	// follow the changed template->renderer link. The records of both templates move, so both are
	// re-analysed on the same warm run through their tracked neighbourhood value; the cache stays
	// RESTORED and nothing else is re-analysed but the edited class and the store files the build
	// rewrote (the store sits inside the analysed paths here).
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
					'expect' => [$this->possiblyUnknownControl(3, 'email', ', ' . self::LINK_CLASS)],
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
			[$this->possiblyUnknownControl(3, 'email', ', ' . self::LINK_CLASS)],
		);
	}

	// Scenario 31 - THE GRANULARITY ROW of scenario 25's edit. The template reads the builder's shape
	// through the bridge's typing, which tracks the builder's file, so exactly the edited builder and
	// the one template reading its form are re-analysed on the first warm run - nothing is discarded
	// wholesale and no unrelated file is touched.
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

	// Scenario 32 - an outside add in ANOTHER file. The form is open only for what first-party code outside its builder
	// adds (a constructor elsewhere adds `late`), so whether `ghost` exists is a judgement of the adds of every file at the
	// end of the run, not of the template's own analysis: a file appearing with an add of `ghost` to any object of the
	// form's class makes it possibly missing, its removal certainly, on the next warm run with only that file analysed
	// again.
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

	// A Form subclass declaring no constructor of its own.
	private function formClassSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchBridgeForm extends \Nette\Application\UI\Form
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

	// A renderer that carries a template link and nothing else: no form the Forms extension could
	// track, so scenario 30's edit reaches the template through the discovery records alone.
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

}
