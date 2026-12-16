<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Events;

use Nette\Utils\FileSystem;
use Tests\OriPhpstan\Nette\Integration\Latte\Invalidation\LatteInvalidationMatrixCase;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use function dirname;
use function file_exists;
use function filemtime;
use function str_replace;
use function touch;

/**
 * A handler the compiled container appends to an event of a grid it creates runs where the grid fires it; a setup added
 * later reaches a warm run as a cold one. Without it, the handler's write is one outside the grid's render paths.
 */
final class ContainerEventHandlersInvalidationTest extends LatteInvalidationMatrixCase
{

	private const DEAD_EVENT = 'ScratchDicGrid.php:7 :: shipmonk.deadProperty.neverRead :: Property ScratchDicGrid::$onReload is never read';

	private const DEAD_RELOAD = 'ScratchDicHandler.php:6 :: shipmonk.deadMethod :: Unused ScratchDicHandler::reload';

	private const POSSIBLY = 'grid.latte:1 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $loaded might not be defined. | '
		. 'ScratchDicGrid::render() assigns it only in a handler of ScratchDicGrid::handleReload(), '
		. 'which the event may not run.';

	public function testASetupAddedToTheContainerReachesAWarmRun(): void
	{
		$outside = static fn (InvalidationScenario $scenario): array => [
			self::DEAD_EVENT,
			self::DEAD_RELOAD,
			'grid.latte:1 :: orisai.nette.latte.possiblyUndefinedVariable :: Variable $loaded might not be defined. | It is'
				. ' assigned on a template of ScratchDicGrid in ' . $scenario->projectRelative('ScratchDicHandler.php')
				. ':8, outside the render paths the analysis follows.',
		];
		$this->assertScenario(
			'container-event-handler',
			[
				[
					'mutate' => fn (InvalidationScenario $scenario) => $this->writeConfig($scenario, true),
					'expect' => [self::DEAD_EVENT, self::DEAD_RELOAD, self::POSSIBLY],
				],
				[
					'mutate' => fn (InvalidationScenario $scenario) => $this->writeConfig($scenario, false),
					'expect' => $outside,
				],
			],
			function (InvalidationScenario $scenario): void {
				$scenario->write('ScratchDicGrid.php', self::gridSource());
				$scenario->write('ScratchDicHandler.php', self::handlerSource());
				$scenario->write('grid.latte', "{\$loaded}\n");
				$this->writeLoader($scenario);
				$this->writeConfig($scenario, false);
			},
			$outside,
		);
	}

	/**
	 * @return array<string, bool|int|string|list<string>>
	 */
	protected function scratchParameters(string $scratchDir): array
	{
		return ['orisai.nette.dic.containerLoader' => $scratchDir . '/dic/loader.php'];
	}

	private function writeLoader(InvalidationScenario $scenario): void
	{
		$loader = <<<'PHP'
<?php declare(strict_types = 1);

require_once '{{ROOT}}/tests/autoload.php';

$dir = __DIR__;
$src = dirname(__DIR__) . '/src';
$autoloader = static function (string $class) use ($src): void {
	$file = $src . '/' . $class . '.php';
	if (is_file($file)) {
		require $file;
	}
};
spl_autoload_register($autoloader);

$loader = new Nette\DI\ContainerLoader($dir . '/cache', true);
$className = $loader->load(
	static function (Nette\DI\Compiler $compiler) use ($dir): void {
		$compiler->loadConfig($dir . '/config.neon');
	},
	['container-event-handler'],
);
$container = new $className([]);

spl_autoload_unregister($autoloader);

return ['default' => $container];

PHP;

		self::writeTouched(
			$scenario->getScratchDir() . '/dic/loader.php',
			str_replace('{{ROOT}}', dirname(__DIR__, 4), $loader),
		);
	}

	private function writeConfig(InvalidationScenario $scenario, bool $setup): void
	{
		$grid = $setup
			? "\tgrid:\n\t\tfactory: ScratchDicGrid\n\t\tsetup:\n\t\t\t- '\$onReload[]' = [@handler, reload]\n"
			: '';

		self::writeTouched(
			$scenario->getScratchDir() . '/dic/config.neon',
			"services:\n\thandler: ScratchDicHandler\n" . $grid,
		);
	}

	/** Writes the file with an mtime past the previous one's second. */
	private static function writeTouched(string $path, string $contents): void
	{
		// Nette's DependencyChecker compares whole-second mtimes, so a rewrite inside one second would not recompile.
		$previous = file_exists($path) ? (int) filemtime($path) : (int) filemtime(__FILE__);
		FileSystem::write($path, $contents);
		touch($path, $previous + 1);
	}

	private static function gridSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchDicGrid extends Nette\Application\UI\Control
{

	/** @var list<callable(self): void> */
	public array $onReload = [];

	public function handleReload(): void
	{
		$this->onReload($this);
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

	private static function handlerSource(): string
	{
		return <<<'PHP'
<?php declare(strict_types = 1);

final class ScratchDicHandler
{

	public function reload(ScratchDicGrid $grid): void
	{
		$grid->template->loaded = true;
	}

}

PHP;
	}

}
