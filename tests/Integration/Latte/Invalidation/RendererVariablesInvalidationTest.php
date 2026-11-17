<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\InstalledVersionsGuard;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function str_replace;

// A template variable PHP code assigns is typed from the assigned expression, read in whichever file declares it: an
// edit of the type there, an assignment moved across the render call and a line shift above an assignment each settle
// a warm run on what a cold one reports, re-analysing exactly the files depending on the edit - as does a local's flow
// changed in the assigning method.
final class RendererVariablesInvalidationTest extends LatteInvalidationMatrixCase
{

	private const PRESENTER = 'ScratchArticlePresenter';

	private const BOX = 'ScratchBoxControl';

	public function testTypeEditedInAnotherFileAndALineShiftAboveTheAssignment(): void
	{
		$this->assertScenario(
			'variables-type-source',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchArticle.php',
						self::articleSource('int'),
					),
					'expect' => [
						'templates/ScratchArticle/default.latte:1 :: property.nonObject :: Cannot access property $length on int.',
						self::flagFinding(),
					],
					'reanalysed' => [
						'ScratchArticle.php',
						'ScratchArticlePresenter.php',
						'templates/ScratchArticle/default.latte',
					],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::PRESENTER . '.php',
						str_replace("{\n\n\tpublic function", "{\n\n\n\n\tpublic function", self::presenterSource()),
					),
					'expect' => [
						'templates/ScratchArticle/default.latte:1 :: property.nonObject :: Cannot access property $length on int.',
						self::flagFinding(),
					],
					'reanalysed' => ['ScratchArticlePresenter.php'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::PRESENTER . '.php',
						str_replace(
							'$this->template->title = $article->getTitle();',
							"\$title = \$article->getTitle();\n\t\tif (\$this->getParameter('short') !== null) {\n\t\t\t\$title = 'x';\n\t\t}\n\n\t\t\$this->template->title = \$title;",
							self::presenterSource(),
						),
					),
					'expect' => [
						'templates/ScratchArticle/default.latte:1 :: property.nonObject :: Cannot access property $length on int|string.',
						self::flagFinding(),
					],
					'reanalysed' => ['ScratchArticlePresenter.php', 'templates/ScratchArticle/default.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchArticle.php', self::articleSource('string'));
				$scenario->write(self::PRESENTER . '.php', self::presenterSource());
				$scenario->write('templates/ScratchArticle/default.latte', "{\$title->length}\n{\$flag}\n");
			},
			[
				'templates/ScratchArticle/default.latte:1 :: property.nonObject :: Cannot access property $length on string.',
				self::flagFinding(),
			],
		);
	}

	public function testAssignmentMovedAcrossTheRenderCall(): void
	{
		$this->assertScenario(
			'variables-after-render',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::BOX . '.php',
						self::boxSource(false),
					),
					'expect' => [
						'box.latte:1 :: variable.undefined :: Undefined variable: $value | ' . self::BOX . '::render() assigns it only after rendering the template.',
					],
					'reanalysed' => [self::BOX . '.php', 'box.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::BOX . '.php',
						self::boxSource(true),
					),
					'expect' => [],
					'reanalysed' => [self::BOX . '.php', 'box.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write(self::BOX . '.php', self::boxSource(true));
				$scenario->write('box.latte', "{\$value + 1}\n");
			},
			[],
		);
	}

	public function testTemplateMatchingAPathPatternCreatedAndDeleted(): void
	{
		$matching = 'pdf/agreement-sk.latte';
		$unused = 'ScratchPdfRenderer.php:6 :: shipmonk.deadMethod :: Unused ScratchPdfRenderer::render';
		$this->assertScenario(
			'variables-path-pattern',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						$matching,
						"{\$title->length}\n",
					),
					'expect' => [
						$unused,
						'pdf/agreement-cs.latte:1 :: property.nonObject :: Cannot access property $length on string.',
						'pdf/agreement-sk.latte:1 :: property.nonObject :: Cannot access property $length on string.',
					],
					// The renderer and the created template. Before 2.3.6 PHPStan also re-analyses every file with an
					// error when a file appears, here the other template.
					'reanalysed' => InstalledVersionsGuard::satisfies('phpstan/phpstan', '>=2.3.6')
						? ['ScratchPdfRenderer.php', 'pdf/agreement-sk.latte']
						: ['ScratchPdfRenderer.php', 'pdf/agreement-cs.latte', 'pdf/agreement-sk.latte'],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->delete($matching),
					'expect' => [
						$unused,
						'pdf/agreement-cs.latte:1 :: property.nonObject :: Cannot access property $length on string.',
					],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchPdfRenderer.php', <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchPdfRenderer
{

	public function render(string $language): string
	{
		$engine = new \Latte\Engine();

		return $engine->renderToString(__DIR__ . '/pdf/agreement-' . $language . '.latte', ['title' => 'x']);
	}

}

PHP);
				$scenario->write('pdf/agreement-cs.latte', "{\$title->length}\n");
			},
			[
				$unused,
				'pdf/agreement-cs.latte:1 :: property.nonObject :: Cannot access property $length on string.',
			],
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

	private static function flagFinding(): string
	{
		return 'templates/ScratchArticle/default.latte:2 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $flag'
			. " might not be defined. | Action 'default' of " . self::PRESENTER . ' assigns it only conditionally in '
			. self::PRESENTER . '::actionDefault().';
	}

	private static function articleSource(string $titleType): string
	{
		return "<?php declare(strict_types = 1);\n\nfinal class ScratchArticle\n{\n\n\tpublic function getTitle(): "
			. $titleType . "\n\t{\n\t\tthrow new \\LogicException();\n\t}\n\n}\n";
	}

	private static function presenterSource(): string
	{
		$presenter = self::PRESENTER;

		return <<<PHP
<?php declare(strict_types = 1);

/**
 * @property-read \\Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template
 */
final class $presenter extends \\Nette\\Application\\UI\\Presenter
{

	public function actionDefault(): void
	{
		\$article = new ScratchArticle();
		\$this->template->title = \$article->getTitle();
		if (\$this->getParameter('flag') !== null) {
			\$this->template->flag = true;
		}
	}

}

PHP;
	}

	private static function boxSource(bool $assignFirst): string
	{
		$box = self::BOX;
		$assignment = "\t\t\$this->template->value = 1;\n";
		$render = "\t\t\$this->template->render(__DIR__ . '/box.latte');\n";
		$body = $assignFirst ? $assignment . $render : $render . $assignment;

		return <<<PHP
<?php declare(strict_types = 1);

/**
 * @property-read \\Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template
 */
final class $box extends \\Nette\\Application\\UI\\Control
{

	public function render(): void
	{
$body	}

}

PHP;
	}

}
