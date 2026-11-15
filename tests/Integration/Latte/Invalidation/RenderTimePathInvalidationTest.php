<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Invalidation;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function str_replace;

// Whether a registration reaches a template depends on the paths rendering it: a view change in another action
// (which leaves the action's own template rendered by no path),
// a registration moved across the render call, a terminator in front of the registration and a line shift each
// settle a warm run on what a cold one reports, re-analysing the renderer and the templates it renders.
final class RenderTimePathInvalidationTest extends LatteInvalidationMatrixCase
{

	private const PRESENTER = 'ScratchOrderPresenter';

	public function testViewChangeInAnotherActionReachesTheTemplate(): void
	{
		$this->assertScenario(
			'path-view-change',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::PRESENTER . '.php',
						self::presenterSource(
							"\t\t\$this->template->addFilter('foo', 'strtoupper');\n",
							"\t\t\$this->setView('a');\n",
						),
					),
					'expect' => [
						"templates/ScratchOrder/a.latte:1 :: orisai.nette.latte.possiblyUnknownFilter :: Latte filter 'foo' might"
							. " not exist - it is registered when action 'a' of ScratchOrderPresenter renders this template, but"
							. " not when action 'b' of ScratchOrderPresenter (view 'a') does.",
						"templates/ScratchOrder/b.latte:1 :: orisai.nette.latte.possiblyUnknownFilter :: Latte filter 'foo' might"
							. ' not exist - ScratchOrderPresenter registers it only elsewhere, as no lifecycle path of'
							. ' ScratchOrderPresenter renders this template.',
					],
					'reanalysed' => [
						'ScratchOrderPresenter.php',
						'templates/ScratchOrder/a.latte',
						'templates/ScratchOrder/b.latte',
					],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::PRESENTER . '.php',
						self::presenterSource("\t\t\$this->template->addFilter('foo', 'strtoupper');\n", ''),
					),
					'expect' => [self::unknownInB()],
				],
			],
			static fn (InvalidationScenario $scenario) => self::seedPresenter($scenario),
			[self::unknownInB()],
		);
	}

	public function testTerminatorInFrontOfARegistrationAndALineShift(): void
	{
		$guarded = static fn (string $exit): string => "\t\tif (\$this->getParameter('x') !== null) {\n\t\t\t$exit\n\t\t}\n\n"
			. "\t\t\$this->template->addFilter('foo', 'strtoupper');\n";
		$this->assertScenario(
			'path-terminator',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::PRESENTER . '.php',
						self::presenterSource($guarded("\$this->redirect('this');"), ''),
					),
					'expect' => [self::unknownInB()],
					'reanalysed' => [
						'ScratchOrderPresenter.php',
						'templates/ScratchOrder/a.latte',
						'templates/ScratchOrder/b.latte',
					],
				],
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						self::PRESENTER . '.php',
						str_replace(
							"{\n\n\tpublic function actionA",
							"{\n\n\n\n\tpublic function actionA",
							self::presenterSource($guarded("\$this->redirect('this');"), ''),
						),
					),
					'expect' => [self::unknownInB()],
					'reanalysed' => ['ScratchOrderPresenter.php'],
				],
			],
			static function (InvalidationScenario $scenario) use ($guarded): void {
				self::seedPresenter($scenario);
				$scenario->write(self::PRESENTER . '.php', self::presenterSource($guarded('return;'), ''));
			},
			[
				"templates/ScratchOrder/a.latte:1 :: orisai.nette.latte.possiblyUnknownFilter :: Latte filter 'foo' might not"
					. " exist - action 'a' of ScratchOrderPresenter registers it only conditionally in"
					. ' ScratchOrderPresenter::actionA().',
				self::unknownInB(),
			],
		);
	}

	public function testRegistrationMovedAcrossTheRenderCall(): void
	{
		$this->assertScenario(
			'path-after-render',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->controlRendering(false),
					),
					'expect' => [
						"shared.latte:2 :: orisai.nette.latte.unknownFilter :: Unknown Latte filter 'fmt' - ScratchControl::render()"
							. ' registers it only after rendering the template.',
					],
					'reanalysed' => ['ScratchControl.php', 'shared.latte'],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $scenario->write(
						self::CONTROL . '.php',
						$this->controlRendering(true),
					),
					'expect' => [],
					'reanalysed' => ['ScratchControl.php', 'shared.latte'],
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write(self::CONTROL . '.php', $this->controlRendering(true));
				$scenario->write('shared.latte', $this->templateFileSource(self::BASE_TEMPLATE, "{='x'|fmt}\n"));
			},
			[],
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

	private function controlRendering(bool $registerFirst): string
	{
		$control = self::CONTROL;
		$baseTemplate = self::BASE_TEMPLATE;
		$registration = "\t\t\$template->addFilter('fmt', 'strtoupper');\n";
		$render = "\t\t\$template->render(__DIR__ . '/shared.latte');\n";
		$body = $registerFirst ? $registration . $render : $render . $registration;

		return <<<PHP
<?php declare(strict_types = 1);

class $control extends \\Nette\\Application\\UI\\Control
{

	public function formatTemplateClass(): ?string
	{
		return $baseTemplate::class;
	}

	public function render(): void
	{
		/** @var $baseTemplate \$template */
		\$template = \$this->getTemplate();
$body	}

}

PHP;
	}

	private static function seedPresenter(InvalidationScenario $scenario): void
	{
		$scenario->write(
			self::PRESENTER . '.php',
			self::presenterSource("\t\t\$this->template->addFilter('foo', 'strtoupper');\n", ''),
		);
		$scenario->write('templates/ScratchOrder/a.latte', "{='x'|foo}\n");
		$scenario->write('templates/ScratchOrder/b.latte', "{='x'|foo}\n");
	}

	private static function presenterSource(string $actionA, string $actionB): string
	{
		$presenter = self::PRESENTER;

		return <<<PHP
<?php declare(strict_types = 1);

/**
 * @property-read \\Nette\\Bridges\\ApplicationLatte\\DefaultTemplate \$template
 */
final class $presenter extends \\Nette\\Application\\UI\\Presenter
{

	public function actionA(): void
	{
$actionA	}

	public function actionB(): void
	{
$actionB	}

}

PHP;
	}

	private static function unknownInB(): string
	{
		return "templates/ScratchOrder/b.latte:1 :: orisai.nette.latte.unknownFilter :: Unknown Latte filter 'foo'.";
	}

}
