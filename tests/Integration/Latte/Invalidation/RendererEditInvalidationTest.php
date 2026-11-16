<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;

// Edits on the PHP side of a renderer: render-time functions, a trait supplying the convention hook,
// the file render() is given, a template assignment, and a presenter's class hierarchy, render
// methods, convention template files and auto-layout. Presenters are linked through a presenter
// mapping read from the scenario's own container loader.
final class RendererEditInvalidationTest extends LatteInvalidationMatrixCase
{

	private const HookTrait = 'ScratchHookTrait';

	private const Presenter = 'ScratchProbePresenter';

	public function testRenderTimeFunctionAddedRetypedAndRemoved(): void
	{
		$this->assertScenario(
			'renderer-function',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->rendererSource(self::addFunction('int') . self::setFile('shared.latte')),
					),
					'expect' => [],
					'reanalysed' => ['ScratchControl.php', 'shared.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->rendererSource(self::addFunction('string') . self::setFile('shared.latte')),
					),
					'expect' => ['shared.latte:2 :: argument.type :: Parameter #1 $v of closure expects string, int given.'],
					'reanalysed' => ['ScratchControl.php', 'shared.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->rendererSource(self::setFile('shared.latte')),
					),
					'expect' => [self::moneyNotFound()],
					'reanalysed' => ['ScratchControl.php', 'shared.latte'],
				],
			],
			fn (InvalidationScenario $scenario) => $this->seedRenderer($scenario, "{=money(1)}\n"),
			[self::moneyNotFound()],
		);
	}

	public function testRenderTimeTagAddedMovedAfterTheRenderAndRemoved(): void
	{
		$register = InstalledVersionsGuard::satisfies('latte/latte', '>=3.0')
			? "\t\t\$template->getLatte()->addExtension(new \\ScratchNoteExtension());\n"
			: "\t\t\$template->getLatte()->addMacro('note', new \\Latte\\Macros\\MacroSet(\$template->getLatte()->getCompiler()));\n";
		$render = self::setFile('shared.latte') . "\t\t\$template->render();\n";
		$unknown = "shared.latte:2 :: orisai.nette.latte.unknownMacro :: Unknown Latte macro or attribute 'note'";
		$this->assertScenario(
			'renderer-tag',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->rendererSource($register . $render),
					),
					'expect' => [],
					'reanalysed' => ['ScratchControl.php', 'shared.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->rendererSource($render . $register),
					),
					'expect' => [$unknown . '. | ScratchControl::render() registers it only after rendering the template.'],
					'reanalysed' => ['ScratchControl.php', 'shared.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->rendererSource($render),
					),
					'expect' => [$unknown . '.'],
					'reanalysed' => ['ScratchControl.php', 'shared.latte'],
				],
			],
			function (InvalidationScenario $scenario) use ($render): void {
				$scenario->write('ScratchNoteExtension.php', self::noteExtensionSource());
				$scenario->write(self::CONTROL . '.php', $this->rendererSource($render));
				$scenario->write('shared.latte', $this->templateFileSource(self::BASE_TEMPLATE, "{note}\n"));
			},
			["shared.latte:2 :: orisai.nette.latte.unknownMacro :: Unknown Latte macro or attribute 'note'."],
		);
	}

	public function testTraitSupplyingTheConventionHookAddedAndRemoved(): void
	{
		$this->assertScenario(
			'renderer-trait',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->rendererSource(self::setFile('shared.latte'), "\tuse " . self::HookTrait . ";\n", false),
					),
					'expect' => [$this->mismatchError(self::OTHER_TEMPLATE)],
					'reanalysed' => ['ScratchControl.php', 'shared.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->rendererSource(self::setFile('shared.latte')),
					),
					'expect' => self::unusedHookTrait(),
					'reanalysed' => ['ScratchControl.php', 'shared.latte'],
				],
			],
			function (InvalidationScenario $scenario): void {
				$this->seedRenderer($scenario, "<p>shared</p>\n");
				$scenario->write(self::HookTrait . '.php', self::hookTraitSource());
			},
			self::unusedHookTrait(),
		);
	}

	public function testRenderFilePathChangedAndAnAssignmentAdded(): void
	{
		$this->assertScenario(
			'renderer-render-file',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->rendererSource("\t\t\$template->render(__DIR__ . '/other.latte');\n"),
					),
					'expect' => [self::orphan('shared.latte')],
					'reanalysed' => ['ScratchControl.php', 'other.latte', 'shared.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->rendererSource(
							"\t\t\$template->x = 1;\n\t\t\$template->render(__DIR__ . '/other.latte');\n",
						),
					),
					'expect' => [self::orphan('shared.latte')],
					'reanalysed' => ['ScratchControl.php', 'other.latte'],
				],
			],
			function (InvalidationScenario $scenario): void {
				$this->seedRenderer($scenario, "<p>shared</p>\n");
				$scenario->write('other.latte', $this->templateFileSource(self::BASE_TEMPLATE, "<p>other</p>\n"));
			},
			[self::orphan('other.latte')],
		);
	}

	public function testPresenterParentSwappedAndBack(): void
	{
		$this->assertScenario(
			'renderer-presenter-parent',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::Presenter . '.php',
						self::presenterSource('ScratchOtherPresenter'),
					),
					'expect' => [self::presenterMismatch()],
					'reanalysed' => ['ScratchProbePresenter.php', 'templates/ScratchProbe/default.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::Presenter . '.php',
						self::presenterSource('ScratchBasePresenter'),
					),
					'expect' => [],
					'reanalysed' => ['ScratchProbePresenter.php', 'templates/ScratchProbe/default.latte'],
				],
			],
			static fn (InvalidationScenario $scenario) => self::seedPresenter($scenario),
		);
	}

	public function testRenderMethodAddedItsTemplateCreatedRenamedAndTheMethodRemoved(): void
	{
		$missing = static fn (InvalidationScenario $scenario): array => [
			'templates/ScratchProbe/default.latte:1 :: orisai.nette.latte.templateMissing :: No template file found for'
			. ' ScratchProbePresenter::missing (tried: ' . $scenario->projectRelative(
				'templates/ScratchProbe/missing.latte',
			)
			. ', ' . $scenario->projectRelative('templates/ScratchProbe.missing.latte') . ').',
		];

		$this->assertScenario(
			'renderer-presenter-view',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::Presenter . '.php',
						self::presenterSource(
							'ScratchBasePresenter',
							"\tpublic function renderMissing(): void\n\t{\n\t}\n\n",
						),
					),
					'expect' => $missing,
					'reanalysed' => ['ScratchProbePresenter.php', 'templates/ScratchProbe/default.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'templates/ScratchProbe/missing.latte',
						$this->templateFileSource(self::BASE_TEMPLATE),
					),
					'expect' => [],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->rename(
						'templates/ScratchProbe/missing.latte',
						'templates/ScratchProbe/gone.latte',
					),
					'expect' => $missing,
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::Presenter . '.php',
						self::presenterSource('ScratchBasePresenter'),
					),
					'expect' => [],
					'reanalysed' => [
						'ScratchProbePresenter.php',
						'templates/ScratchProbe/default.latte',
						'templates/ScratchProbe/gone.latte',
					],
				],
			],
			static fn (InvalidationScenario $scenario) => self::seedPresenter($scenario),
		);
	}

	public function testAutoLayoutCreatedItsBlocksEditedAndDeleted(): void
	{
		$unknownSidebar = static fn (InvalidationScenario $scenario): array => [
			"templates/@layout.latte:3 :: orisai.nette.latte.possiblyUnknownBlock :: Block 'sidebar' might not exist. | It is"
			. " not reachable from '" . $scenario->projectRelative(
				'templates/@layout.latte',
			) . "', and a layout gets blocks"
			. ' from the templates extending it, which are not all known.',
		];

		$this->assertScenario(
			'renderer-presenter-layout',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'templates/@layout.latte',
						$this->templateFileSource(self::BASE_TEMPLATE, "{include content}\n{include sidebar}\n"),
					),
					'expect' => $unknownSidebar,
					'reanalysed' => [
						'ScratchBasePresenter.php',
						'ScratchOtherPresenter.php',
						'ScratchProbePresenter.php',
						'templates/@layout.latte',
						'templates/ScratchProbe/default.latte',
					],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'templates/ScratchProbe/default.latte',
						$this->templateFileSource(
							self::BASE_TEMPLATE,
							"{block content}<p>x</p>{/block}\n{block sidebar}<p>s</p>{/block}\n",
						),
					),
					'expect' => [],
					'reanalysed' => ['templates/@layout.latte', 'templates/ScratchProbe/default.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						'templates/ScratchProbe/default.latte',
						$this->templateFileSource(self::BASE_TEMPLATE, "{block content}<p>x</p>{/block}\n"),
					),
					'expect' => $unknownSidebar,
					'reanalysed' => ['templates/@layout.latte', 'templates/ScratchProbe/default.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete(
						'templates/@layout.latte',
					),
					'expect' => [],
					'reanalysed' => [
						'ScratchBasePresenter.php',
						'ScratchOtherPresenter.php',
						'ScratchProbePresenter.php',
						'templates/ScratchProbe/default.latte',
					],
				],
			],
			function (InvalidationScenario $scenario): void {
				self::seedPresenter($scenario);
				$scenario->write(
					'templates/ScratchProbe/default.latte',
					$this->templateFileSource(self::BASE_TEMPLATE, "{block content}<p>x</p>{/block}\n"),
				);
			},
		);
	}

	protected function scratchParameters(string $scratchDir): array
	{
		$loader = $scratchDir . '/mapping-loader.php';
		FileSystem::write($loader, <<<'PHP'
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

		return ['orisai.nette.latte.templateFactoryContainerLoader' => $loader];
	}

	private function seedRenderer(InvalidationScenario $scenario, string $body): void
	{
		$scenario->write(self::CONTROL . '.php', $this->rendererSource(self::setFile('shared.latte')));
		$scenario->write('shared.latte', $this->templateFileSource(self::BASE_TEMPLATE, $body));
	}

	private static function seedPresenter(InvalidationScenario $scenario): void
	{
		$scenario->write(
			'ScratchBasePresenter.php',
			self::basePresenterSource('ScratchBasePresenter', self::BASE_TEMPLATE),
		);
		$scenario->write(
			'ScratchOtherPresenter.php',
			self::basePresenterSource('ScratchOtherPresenter', self::OTHER_TEMPLATE),
		);
		$scenario->write(self::Presenter . '.php', self::presenterSource('ScratchBasePresenter'));
		$scenario->write(
			'templates/ScratchProbe/default.latte',
			'{templateType ' . self::BASE_TEMPLATE . "}\n<p>default</p>\n",
		);
	}

	private function rendererSource(string $body, string $use = '', bool $hook = true): string
	{
		$control = self::CONTROL;
		$baseTemplate = self::BASE_TEMPLATE;
		$hookSource = $hook
			? "\tpublic function formatTemplateClass(): ?string\n\t{\n\t\treturn $baseTemplate::class;\n\t}\n"
			: '';

		return <<<PHP
<?php declare(strict_types = 1);

class $control extends \Nette\Application\UI\Control
{

$use$hookSource
	public function render(): void
	{
		/** @var $baseTemplate \$template */
		\$template = \$this->getTemplate();
$body	}

}

PHP;
	}

	private static function hookTraitSource(): string
	{
		$trait = self::HookTrait;
		$otherTemplate = self::OTHER_TEMPLATE;

		return <<<PHP
<?php declare(strict_types = 1);

trait $trait
{

	public function formatTemplateClass(): ?string
	{
		return $otherTemplate::class;
	}

}

PHP;
	}

	private static function basePresenterSource(string $class, string $templateClass): string
	{
		return <<<PHP
<?php declare(strict_types = 1);

abstract class $class extends \Nette\Application\UI\Presenter
{

	public function formatTemplateClass(): ?string
	{
		return $templateClass::class;
	}

}

PHP;
	}

	private static function presenterSource(string $parent, string $members = ''): string
	{
		$presenter = self::Presenter;

		return <<<PHP
<?php declare(strict_types = 1);

final class $presenter extends $parent
{

	public function renderDefault(): void
	{
	}

$members}

PHP;
	}

	private static function noteExtensionSource(): string
	{
		if (!InstalledVersionsGuard::satisfies('latte/latte', '>=3.0')) {
			return "<?php declare(strict_types = 1);\n\nfinal class ScratchNoteExtension\n{\n\n}\n";
		}

		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchNoteExtension extends \Latte\Extension
{

	public function getTags(): array
	{
		return ['note' => [self::class, 'create']];
	}

	public static function create(\Latte\Compiler\Tag $tag): \Latte\Compiler\Node
	{
		return new \Latte\Compiler\Nodes\NopNode();
	}

}

PHP;
	}

	private static function addFunction(string $type): string
	{
		return "\t\t\$template->addFunction('money', static fn ($type \$v): string => '');\n";
	}

	private static function setFile(string $file): string
	{
		return "\t\t\$template->setFile(__DIR__ . '/$file');\n";
	}

	private static function moneyNotFound(): string
	{
		return 'shared.latte:2 :: function.notFound :: Function money not found.';
	}

	private static function presenterMismatch(): string
	{
		return 'templates/ScratchProbe/default.latte:1 :: orisai.nette.latte.templateTypeMismatch :: Template declares'
			. ' {templateType ScratchBaseTemplate} but renderer ScratchProbePresenter pairs ScratchOtherTemplate.';
	}

	private static function orphan(string $template): string
	{
		return "$template:1 :: orisai.nette.latte.orphanTemplate :: No analysable render, include or layout path reaches"
			. ' this template file.';
	}

	/**
	 * @return list<string>
	 */
	private static function unusedHookTrait(): array
	{
		return [
			self::HookTrait . '.php:3 :: trait.unused :: Trait ' . self::HookTrait . ' is used zero times and is not analysed.',
			self::HookTrait . '.php:6 :: shipmonk.deadMethod :: Unused ' . self::HookTrait . '::formatTemplateClass',
		];
	}

}
