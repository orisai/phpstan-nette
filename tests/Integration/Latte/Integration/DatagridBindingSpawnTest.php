<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Integration;

use Nette\Utils\FileSystem;
use Nette\Utils\Strings;
use OriPhpstan\Nette\Latte\Packages\Datagrid\DatagridModel;
use ReflectionClass;
use Tests\OriPhpstan\Nette\Integration\Configuration\ConfigurationCorpus;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\DetectorLatteProvider;
use Tests\OriPhpstan\Nette\Toolkit\InvalidationScenario;
use Tests\OriPhpstan\Nette\Toolkit\LattePhpstanConfig;
use Tests\OriPhpstan\Nette\Toolkit\ScratchProject;
use Tests\OriPhpstan\Nette\Toolkit\TempDirectory;
use function class_exists;
use function dirname;
use function implode;
use function str_replace;
use function strlen;
use function strrpos;
use function substr;

/**
 * A template handed to ublaboo/datagrid by its path is reached through the grid's include sites, with what they pass.
 */
final class DatagridBindingSpawnTest extends BaseTestCase
{

	private const REAL_CONFIG_PATH = __DIR__ . '/Fixtures/integration.neon';

	private InvalidationScenario $scenario;

	private DatagridModel $model;

	protected function setUp(): void
	{
		parent::setUp();
		$model = DatagridModel::installed();
		self::assertNotNull($model);
		$this->model = $model;
		$projectRoot = dirname(__DIR__, 4);
		$detector = DetectorLatteProvider::exists() ? ['shipmonkDeadCode.usageProviders.latte.enabled' => false] : [];
		$this->scenario = InvalidationScenario::create(
			$projectRoot,
			'datagrid-binding',
			static fn (array $paths, string $tmpDir): string => LattePhpstanConfig::create(
				self::REAL_CONFIG_PATH,
				$paths,
				$tmpDir,
				[
					'orisai.nette.latte.discovery.enabled' => true,
					'orisai.nette.latte.discovery.storePath' => dirname($paths[0]) . '/discovery',
					'scanDirectories' => [dirname($paths[0]) . '/vendorlike'],
				] + $detector,
			)->getConfigPath(),
		);
		FileSystem::createDir($this->scenario->getScratchDir() . '/vendorlike');
	}

	protected function tearDown(): void
	{
		$this->scenario->cleanup();
		parent::tearDown();
	}

	public function testTheTemplatesOfColumnsActionsFiltersAndTheItemDetail(): void
	{
		$this->writePhp('GridPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class GridPresenter extends \Nette\Application\UI\Presenter
{

	protected function createComponentGrid(): GRID
	{
		$grid = new GRID();
		$grid->addColumnText('name', 'Name')->setTemplate(__DIR__ . '/column.latte', ['x' => 1]);
		$grid->addAction('edit', 'Edit')->setTemplate(__DIR__ . '/action.latte');
		$grid->addFilterText('name', 'Name')->setTemplate(__DIR__ . '/filter.latte');
		$grid->setItemsDetail(__DIR__ . '/detail.latte')->setTemplateParameters(['d' => 'x']);

		return $grid;
	}

}

PHP);
		$this->scenario->write('column.latte', "{\$row->getId()}{\$item}{\$x->foo()}{\$nope}\n");
		$this->scenario->write(
			'action.latte',
			"{\$row->getId()}{\$item}{\$nope}<a n:href=\"edit!\">{link Foo:bar}</a>{\$control->getName()}\n",
		);
		$this->scenario->write('filter.latte', "{\$filter->getKey()}{\$input}{\$outer->foo()}{\$nope}\n");
		$this->scenario->write('detail.latte', "{\$item}{\$_form->getName()}{\$d->foo()}{\$nope}\n");

		$open = " | The {include} in '<site>' passes the variables of the grid's template, which the analysis does not model, so"
			. ' the variables of this template are not known completely.';
		self::assertSame(
			implode("\n", [
				self::unknownControl('Foo:bar'),
				self::unknownControl('edit!'),
				'action.latte:1 :: variable.undefined :: Variable $control might not be defined.'
					. $open,
				'action.latte:1 :: variable.undefined :: Variable $nope might not be defined.'
					. $open,
				'column.latte:1 :: method.nonObject :: Cannot call method foo() on int.',
				'column.latte:1 :: variable.undefined :: Variable $nope might not be defined.'
					. $open,
				'detail.latte:1 :: method.nonObject :: Cannot call method foo() on string.',
				'detail.latte:1 :: variable.undefined :: Variable $nope might not be defined.'
					. $open,
				'filter.latte:1 :: method.nonObject :: Cannot call method foo() on bool.',
				'filter.latte:1 :: variable.undefined :: Variable $nope might not be defined.'
					. $open,
			]),
			$this->errors(),
		);
	}

	public function testAFilterTemplateRenderedInsideAndOutsideTheHeader(): void
	{
		$this->writePhp('GridPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class GridPresenter extends \Nette\Application\UI\Presenter
{

	protected function createComponentGrid(): GRID
	{
		$grid = new GRID();
		$grid->addFilterDate('date', 'Date')->setTemplate(__DIR__ . '/filter-date.latte');

		return $grid;
	}

}

PHP);
		$this->scenario->write(
			'filter-date.latte',
			"{if \$outer}\n{\$filter->getKey()}\n{else}\n{\$input}\n{/if}\n{\$outer ? 'a' : 'b'}\n",
		);

		self::assertSame('(no errors)', $this->errors());
	}

	public function testAPathLeadingUpFromTheDirectoryOfTheGrid(): void
	{
		$this->writePhp('GridPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class GridPresenter extends \Nette\Application\UI\Presenter
{

	protected function createComponentGrid(): GRID
	{
		$grid = new GRID();
		$grid->addFilterText('name', 'Name')->setTemplate(__DIR__ . '/filters/../filter.latte');

		return $grid;
	}

}

PHP);
		$this->scenario->write('filters/other.latte', "{parameters string \$other}\n{\$other}\n");
		$this->scenario->write('filter.latte', "{\$filter->getKey()}{\$outer->foo()}\n");

		self::assertSame(
			implode("\n", [
				'filter.latte:1 :: method.nonObject :: Cannot call method foo() on bool.',
				'filters/other.latte:1 :: orisai.nette.latte.orphanTemplate :: No analysable render, include or layout path'
					. ' reaches this template file.',
			]),
			$this->errors(),
		);
	}

	public function testAFilterTemplateDeclaringParametersSeesOnlyThem(): void
	{
		$this->writePhp('GridPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class GridPresenter extends \Nette\Application\UI\Presenter
{

	protected function createComponentGrid(): GRID
	{
		$grid = new GRID();
		$grid->addFilterText('name', 'Name')->setTemplate(__DIR__ . '/filter.latte');

		return $grid;
	}

}

PHP);
		$this->scenario->write('filter.latte', "{parameters \$filter}\n{\$filter->getKey()}{\$input}{\$nope}\n");

		self::assertSame(
			implode("\n", [
				'filter.latte:2 :: variable.undefined :: Undefined variable: $input',
				'filter.latte:2 :: variable.undefined :: Undefined variable: $nope',
			]),
			$this->errors(),
		);
	}

	public function testAMissingFileAndAPathNotKnown(): void
	{
		$outside = TempDirectory::path('datagrid-outside', '.latte');
		FileSystem::write($outside, "{\$anything}\n");
		$this->writePhp('/vendorlike/GridPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

namespace Vendorlike;

abstract class GridPresenter extends \Nette\Application\UI\Presenter
{

	protected function createComponentVendorGrid(): GRID
	{
		$grid = new GRID();
		$grid->addColumnText('v', 'V')->setTemplate(__DIR__ . '/missing.latte');

		return $grid;
	}

}

PHP);
		$this->writePhp('GridPresenter.php', str_replace('OUTSIDE', $outside, <<<'PHP'
<?php declare(strict_types = 1);

final class GridPresenter extends \Vendorlike\GridPresenter
{

	public string $file = '';

	protected function createComponentGrid(): GRID
	{
		$grid = new GRID();
		$grid->addColumnText('a', 'A')->setTemplate(__DIR__ . '/missing.latte');
		$grid->addColumnText('b', 'B')->setTemplate($this->file);
		$grid->addColumnText('c', 'C')->setTemplate('OUTSIDE');
		$grid->addColumnText('d', 'D')->setTemplate('relative.latte');

		return $grid;
	}

}

PHP));

		$grid = $this->model->getGridClass();
		$column = substr($grid, 0, (int) strrpos($grid, '\\') + 1) . 'Column\\Column';
		self::assertSame(
			implode("\n", [
				'GridPresenter.php:11 :: orisai.nette.latte.templateMissing :: Template file \'missing.latte\' does not'
					. ' exist. | Handed to ' . $column . '::setTemplate().',
				'GridPresenter.php:3 :: orisai.nette.latte.fileDiscoveryOpaque :: Template file discovery is opaque. | the'
					. ' template path handed to ' . $column . '::setTemplate() is not a constant string.',
				'GridPresenter.php:3 :: orisai.nette.latte.fileDiscoveryOpaque :: Template file discovery is opaque. | the'
					. ' template path handed to ' . $column . '::setTemplate() is relative, which the grid\'s templates'
					. ' resolve.',
			]),
			$this->errors(),
		);
	}

	public function testEditingTheBoundVariablesRetypesTheTemplateWarmAsCold(): void
	{
		$presenter = static fn (string $value): string => <<<PHP
<?php declare(strict_types = 1);

final class GridPresenter extends \\Nette\\Application\\UI\\Presenter
{

	protected function createComponentGrid(): GRID
	{
		\$grid = new GRID();
		\$grid->addColumnText('name', 'Name')->setTemplate(__DIR__ . '/column.latte', ['x' => $value]);

		return \$grid;
	}

}

PHP;
		$this->writePhp('GridPresenter.php', $presenter('1'));
		$this->scenario->write('column.latte', "{\$x->foo()}\n");
		self::assertSame('column.latte:1 :: method.nonObject :: Cannot call method foo() on int.', $this->errors());

		$this->writePhp('GridPresenter.php', $presenter("'a'"));
		$warm = $this->errors();
		self::assertSame('column.latte:1 :: method.nonObject :: Cannot call method foo() on string.', $warm);
		self::assertSame($warm, $this->normalized($this->scenario->cold()->getErrorText()));
	}

	public function testTheFormTagsOfAFilterAreNotJudged(): void
	{
		$this->writePhp('GridPresenter.php', <<<'PHP'
<?php declare(strict_types = 1);

final class GridPresenter extends \Nette\Application\UI\Presenter
{

	protected function createComponentGrid(): GRID
	{
		$grid = new GRID();
		$grid->addFilterText('name', 'Name')->setTemplate(__DIR__ . '/filter.latte');

		return $grid;
	}

}

PHP);
		$this->scenario->write('filter.latte', "{input nmae}\n");

		self::assertStringContainsString(
			'filter.latte:1 :: orisai.nette.latteForms.formOpaque :: The form these tags outside a {form} are rendered in'
				. ' is not known: their names are not checked.',
			$this->errors(),
		);
	}

	public function testTheGridsTemplatesOutsideTheProjectRootGiveNoEdges(): void
	{
		$project = ScratchProject::create('datagrid-outside-root');
		try {
			$project->write('src/GridPresenter.php', str_replace('GRID', '\\' . $this->model->getGridClass(), <<<'PHP'
<?php declare(strict_types = 1);

final class GridPresenter extends \Nette\Application\UI\Presenter
{

	protected function createComponentGrid(): GRID
	{
		$grid = new GRID();
		$grid->addColumnText('name', 'Name')->setTemplate(__DIR__ . '/column.latte', ['x' => 1]);

		return $grid;
	}

}

PHP));
			$project->write('src/column.latte', "{\$x->foo()}\n");
			$result = $project->analyse(
				ConfigurationCorpus::PHPSTAN_NETTE_SWITCHES + [
					'fileExtensions' => ['php', 'latte'],
					'orisai' => [
						'nette' => [
							'latte' => [
								'enabled' => true,
								'discovery' => ['enabled' => true, 'storePath' => $project->path('discovery')],
							],
						],
					],
				],
				['src'],
			);
			self::assertSame([], $result['errors'], $result['stderr']);
			$findings = [];
			foreach ($result['messages'] as $message) {
				$findings[] = str_replace($project->path('src') . '/', '', $message['file']) . ':' . $message['line']
					. ' ' . $message['identifier'] . ' ' . $message['message'];
			}

			self::assertSame([], $findings);
		} finally {
			$project->cleanup();
		}
	}

	/**
	 * @param string $file relative to the analysed directory, or to the scratch directory when it starts with a slash
	 */
	private function writePhp(string $file, string $source): void
	{
		$source = str_replace('GRID', '\\' . $this->model->getGridClass(), $source);
		if ($file[0] === '/') {
			FileSystem::write($this->scenario->getScratchDir() . $file, $source);
		} else {
			$this->scenario->write($file, $source);
		}
	}

	private function errors(): string
	{
		return $this->normalized($this->scenario->settle()->getErrorText());
	}

	private function normalized(string $text): string
	{
		$grid = $this->model->getGridClass();
		self::assertTrue(class_exists($grid));
		$templates = dirname((string) (new ReflectionClass($grid))->getFileName())
			. '/' . DatagridModel::TEMPLATES_DIRECTORY;

		// Which include site of the grid's templates a reason names differs between its majors.
		return Strings::replace(
			str_replace(
				[substr($templates, strlen($this->scenario->getProjectRoot()) + 1), $this->scenario->projectRelative(
					'',
				)],
				['<templates>', ''],
				$text,
			),
			"~<templates>/[a-z_]+\\.latte'~",
			"<site>'",
		);
	}

	private static function unknownControl(string $destination): string
	{
		return "action.latte:1 :: orisai.nette.link.linkingClassOpaque :: Link destination '$destination' is made by the"
			. ' control rendering the template, which is not known: the link is not checked.';
	}

}
