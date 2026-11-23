<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Events;

use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function str_replace;

// A handler a presenter appends to an event of a grid runs where the grid fires it: the presenter's file is read for
// the grid's template, so an edit of the handler there settles a warm run on what a cold one reports.
final class CrossClassEventHandlersInvalidationTest extends LatteInvalidationMatrixCase
{

	private const DEAD = 'ScratchEventGrid.php:7 :: shipmonk.deadProperty.neverRead :: Property ScratchEventGrid::$onReload is never read';

	public function testAnEditOfTheAppendingFileReanalysesTheTemplateOfTheFiringClass(): void
	{
		$this->assertScenario(
			'cross-class-event-handler',
			[
				[
					'mutate' => static fn (InvalidationScenario $scenario) => $scenario->write(
						'ScratchEventPresenter.php',
						str_replace('->loaded = true', '->other = true', self::presenterSource()),
					),
					'expect' => [
						self::DEAD,
						'grid.latte:1 :: variable.undefined :: Undefined variable: $loaded',
					],
					'reanalysed' => ['ScratchEventGrid.php', 'ScratchEventPresenter.php', 'grid.latte'],
				],
			],
			static function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchEventGrid.php', self::gridSource());
				$scenario->write('ScratchEventPresenter.php', self::presenterSource());
				$scenario->write('grid.latte', "{\$loaded}\n");
			},
			[
				self::DEAD,
				'grid.latte:1 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $loaded might not be defined. | '
					. 'ScratchEventGrid::render() assigns it only in a handler of ScratchEventGrid::handleReload(), '
					. 'which the event may not run.',
			],
		);
	}

	private static function gridSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchEventGrid extends Nette\Application\UI\Control
{

	/** @var list<callable(): void> */
	public array $onReload = [];

	public function handleReload(): void
	{
		$this->onReload();
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/grid.latte');
		$template->render();
	}

}

PHP;
	}

	private static function presenterSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchEventPresenter extends Nette\Application\UI\Presenter
{

	protected function createComponentGrid(): ScratchEventGrid
	{
		$grid = new ScratchEventGrid();
		$grid->onReload[] = function () use ($grid): void {
			$grid->template->loaded = true;
		};

		return $grid;
	}

}

PHP;
	}

}
