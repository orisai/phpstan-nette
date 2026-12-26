<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms;

use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use OriPhpstan\Nette\Latte\Packages\Datagrid\DatagridModel;
use Tests\OriPhpstan\Nette\Toolkit\AnalysisRun;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\DetectorLatteProvider;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use function dirname;
use function explode;
use function sort;
use function str_replace;

/**
 * A part ublaboo/datagrid adds to its filter form with a feature may not exist where the template checks the feature, and
 * exists where it checks the part.
 */
final class DatagridFilterFormSpawnTest extends BaseTestCase
{

	private InvalidationScenario $scenario;

	private string $grid;

	protected function setUp(): void
	{
		parent::setUp();
		$model = DatagridModel::installed();
		self::assertNotNull($model);
		$this->grid = $model->getGridClass();
		$detector = DetectorLatteProvider::exists() ? ['shipmonkDeadCode.usageProviders.latte.enabled' => false] : [];
		$this->scenario = InvalidationScenario::create(
			dirname(__DIR__, 3),
			'datagrid-parts',
			static fn (array $paths, string $tmpDir): string => LattePhpstanConfig::create(
				__DIR__ . '/../Latte/Integration/Fixtures/integration.neon',
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.discovery.enabled' => true,
					'orisai.nette.latte.discovery.storePath' => dirname($paths[0]) . '/discovery',
				] + $detector,
				[dirname($paths[0]) . '/autoload.php'],
			)->getConfigPath(),
		);
		$autoload = <<<'PHP'
<?php declare(strict_types = 1);

require_once 'ROOT/tests/autoload.php';
spl_autoload_register(static function (string $class): void {
	$file = __DIR__ . '/src/' . $class . '.php';
	if (is_file($file)) {
		require $file;
	}
});

PHP;
		FileSystem::write(
			$this->scenario->getScratchDir() . '/autoload.php',
			str_replace('ROOT', dirname(__DIR__, 3), $autoload),
		);
	}

	protected function tearDown(): void
	{
		$this->scenario->cleanup();
		parent::tearDown();
	}

	public function testOnlyACheckOfTheFormPartProvesIt(): void
	{
		$this->scenario->withTipsOf('orisai.nette.component.possiblyNoSuchComponent');
		$this->scenario->write('PartsGrid.php', <<<PHP
<?php declare(strict_types = 1);

final class PartsGrid extends \\{$this->grid}
{

	public function getOriginalTemplateFile(): string
	{
		return __DIR__ . '/PartsGrid.latte';
	}

}

PHP);
		$this->scenario->write('PartsGrid.latte', <<<'LATTE'
{form filter}
{if $inlineEdit}{input $filter['inline_edit']['submit']}{/if}
{if $inlineAdd}{input $filter['inline_add']['submit']}{/if}
{if $control->isPaginated()}{input $filter['perPage']}{/if}
{if !$control->hasAutoSubmit()}{input $filter['filter']['submit']}{/if}
{ifset $filter['inline_edit']['submit']}{input $filter['inline_edit']['submit']}{/ifset}
{ifset $filter['inline_edit']['_id']}{input $filter['inline_edit']['_id']}{/ifset}
{ifset $filter['perPage']}{input $filter['perPage'], class => 'x'}{label $filter['perPage'] /}{/ifset}
{if isset($filter['perPage'])}{$filter['perPage']->getValue()}{/if}
{ifset $filter['perPage_submit']}<input n:name="$filter['perPage_submit']">{/ifset}
<input n:ifset="$filter['inline_add']['cancel']" n:name="$filter['inline_add']['cancel']">
{ifset $filter['inline_edit']}{input $filter['inline_edit']['submit']}{/ifset}
{ifset $filter['inline_edit']['submit']}{input $filter['inline_edit']['sumbit']}{/ifset}
{if isset($filter['filter']['submit'])}{input $filter['filter']['submit']}{/if}
{/form}

LATTE);

		$run = $this->scenario->settle();
		foreach (
			[
				[2, 'submit', 'inline_edit', '$inlineEdit', '$filter[\'inline_edit\'][\'submit\']'],
				[3, 'submit', 'inline_add', '$inlineAdd', '$filter[\'inline_add\'][\'submit\']'],
				[4, 'perPage', null, '$control->isPaginated()', '$filter[\'perPage\']'],
				[5, 'submit', 'filter', '!$control->hasAutoSubmit()', '$filter[\'filter\'][\'submit\']'],
				[12, 'submit', 'inline_edit', null, ''],
			] as [$line, $name, $container, $condition, $check]
		) {
			$method = $this->grid . '::createComponentFilter()';
			self::assertStringContainsString(
				"PartsGrid.latte:$line :: orisai.nette.component.possiblyNoSuchComponent :: Form component '$name' may not"
					. ' exist. | The form holds it on some paths only.'
					. ($container === null ? '' : " $method adds it to '$container' on some paths only.")
					. ($condition === null
						? ' Check it with isset() or getComponent($name, false) first.'
						: " The condition `$condition` around it reads the same as the one that adds '$name' in $method, but"
							. ' it is evaluated again and may give another result. Check the control instead: {ifset ' . $check . '}.'),
				$run->getErrorText(),
			);
		}

		self::assertSame(
			[
				'PartsGrid.latte:2 submit',
				'PartsGrid.latte:3 submit',
				'PartsGrid.latte:4 perPage',
				'PartsGrid.latte:5 submit',
				'PartsGrid.latte:12 submit',
				'PartsGrid.latte:13 sumbit',
			],
			$this->missing($run),
		);
	}

	/**
	 * @return list<string> the file, the line and the name of each child that may be missing
	 */
	private function missing(AnalysisRun $run): array
	{
		$missing = [];
		foreach (explode("\n", $run->getErrorText()) as $error) {
			$match = Strings::match(
				$error,
				"~^(?<file>\\S+):(?<line>\\d+) :: orisai\\.nette\\.component\\.possiblyNoSuchComponent :: Form component '(?<name>[^']+)' may~",
			);
			if ($match !== null) {
				$missing[] = [$match['file'], (int) $match['line'], $match['name']];
			}
		}

		sort($missing);
		$lines = [];
		foreach ($missing as [$file, $line, $name]) {
			$lines[] = $file . ':' . $line . ' ' . $name;
		}

		return $lines;
	}

}
