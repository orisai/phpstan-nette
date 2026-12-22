<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Latte\Parity\Datagrid;

use Nette\Utils\FileSystem;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Packages\Datagrid\DatagridModel;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use Tests\OriPhpstan\Nette\Toolkit\TestAdapter;
use function array_combine;
use function array_keys;
use function array_map;
use function basename;
use function class_exists;
use function dirname;
use function explode;
use function glob;
use function sort;
use function sprintf;
use function str_replace;
use function version_compare;

/**
 * The datagrid model against the installed ublaboo/datagrid: the methods it reads, the include sites of the grid's
 * templates and the arguments they pass.
 */
final class DatagridModelParityTest extends BaseTestCase
{

	public function testTheMethodsTakingAPathTakeItWhereTheModelReadsIt(): void
	{
		$model = $this->model();
		foreach ($model->calls() as $key => $call) {
			[$class, $method] = explode('::', $key, 2);
			$reflection = new ReflectionMethod($class, $method);
			self::assertSame($class, $reflection->getDeclaringClass()->getName(), $key);

			$file = $reflection->getParameters()[$call['file']];
			self::assertSame($method === 'setItemsDetail' ? 'detail' : 'template', $file->getName(), $key);

			if ($call['variables'] !== null) {
				self::assertSame('array', self::typeName($reflection->getParameters()[$call['variables']]->getType()));
			}

			foreach ($call['parametersCalls'] as $name => $position) {
				$returned = self::typeName($reflection->getReturnType());
				$later = new ReflectionMethod($returned, $name);
				self::assertSame('array', self::typeName($later->getParameters()[$position]->getType()), $name);
			}
		}

		self::assertNotNull($model->callOf(
			$model->getGridClass(),
			'SETITEMSDETAIL',
		));
		self::assertNull($model->callOf($model->getGridClass(), 'setTemplateParameters'));
	}

	public function testEveryConcreteColumnIsAColumnOrAnAction(): void
	{
		$model = $this->model();
		$namespace = dirname(str_replace('\\', '/', $model->getGridClass()));
		$directory = dirname((string) (self::classOf($model->getGridClass()))->getFileName()) . '/Column';
		$sites = [];
		$files = glob($directory . '/*.php');
		self::assertIsArray($files);
		foreach ($files as $file) {
			$reflection = self::classOf(str_replace('/', '\\', $namespace) . '\Column\\' . basename($file, '.php'));
			if (
				$reflection->isAbstract()
				|| !$reflection->isSubclassOf(str_replace('/', '\\', $namespace) . '\Column\Column')
			) {
				continue;
			}

			$sites[basename($file, '.php')] = $model->sitesOf(
				str_replace('/', '\\', $namespace) . '\Column\Column::setTemplate',
				static fn (string $ancestor): bool => $reflection->getName() === $ancestor
					|| $reflection->isSubclassOf($ancestor),
			);
		}

		self::assertSame(
			[
				'Action' => [DatagridModel::SITE_ACTION],
				'ActionCallback' => [DatagridModel::SITE_ACTION],
				'ColumnDateTime' => [DatagridModel::SITE_COLUMN],
				'ColumnLink' => [DatagridModel::SITE_COLUMN],
				'ColumnNumber' => [DatagridModel::SITE_COLUMN],
				'ColumnStatus' => [DatagridModel::SITE_COLUMN],
				'ColumnText' => [DatagridModel::SITE_COLUMN],
				'MultiAction' => [DatagridModel::SITE_ACTION],
			],
			$sites,
		);
		self::assertSame(
			[DatagridModel::SITE_COLUMN, DatagridModel::SITE_ACTION],
			$model->sitesOf(
				str_replace('/', '\\', $namespace) . '\Column\Column::setTemplate',
				static fn (string $ancestor): bool => false,
			),
		);
		self::assertTrue(class_exists($model->getRowClass()));
		self::assertTrue(class_exists($model->getItemDetailClass()));
	}

	public function testTheIncludeSitesOfTheGridsTemplatesPassWhatTheModelSays(): void
	{
		$model = $this->model();
		$directory = dirname((string) (self::classOf($model->getGridClass()))->getFileName())
			. '/' . DatagridModel::TEMPLATES_DIRECTORY;
		$adapter = TestAdapter::create();

		$found = [];
		foreach ($model->sites() as $kind => $sites) {
			foreach ($sites as $site) {
				$source = FileSystem::read($directory . '/' . $site['template']);
				$matching = [];
				foreach ($adapter->extractFacts(
					$source,
					$site['template'],
				)->getTemplateFacts()->getIncludeSites() as $include) {
					if (
						$include->getKind() === IncludeTarget::KIND_DYNAMIC
						&& $include->getRawTarget() === $site['target']
					) {
						$matching[] = $include->getTag() . ' ' . $include->getArgsSource();
						$literals = [];
						foreach ($adapter->parseTagArguments($include->getArgsSource()) as $argument) {
							if ($argument->getName() !== null && $argument->getLiteralType() !== null) {
								$literals[$argument->getName()] = $argument->getLiteralType();
							}
						}

						self::assertSame($site['literals'], $literals, $site['template'] . ' ' . $site['target']);
					}
				}

				$found[$kind . ' ' . $site['template'] . ' ' . $site['target']] = $matching;
			}
		}

		$columnArguments = $this->newerThan73()
			? "(expand) ['row' => \$row, 'item' => \$item, ...\$column->getTemplateVariables()]"
			: 'row => $row, item => $item, (expand) $column->getTemplateVariables()';
		$actionArguments = $this->newerThan73()
			? "(expand) ['item' => \$item, ...\$action->getTemplateVariables(), 'row' => \$row]"
			: 'item => $item, (expand) $action->getTemplateVariables(), row => $row';
		$multiActionArguments = $this->newerThan73()
			? "(expand) ['item' => \$row->getItem(), ...\$action->getTemplateVariables(), 'row' => \$row]"
			: 'item => $row->getItem(), (expand) $action->getTemplateVariables(), row => $row';
		self::assertSame(
			[
				'column datagrid.latte $column->getTemplate()' => ['include ' . $columnArguments],
				'action datagrid.latte $action->getTemplate()' => ['include ' . $actionArguments],
				'action column_multi_action.latte $action->getTemplate()' => ['include ' . $multiActionArguments],
				'filter datagrid.latte $f->getTemplate()' => [
					"include filter => \$f, input => \$form['filter'][\$f->getKey()], outer => TRUE",
				],
				'filter datagrid.latte $filters[$key]->getTemplate()' => [
					'include filter => $filters[$key], input => $i, outer => FALSE',
				],
				'itemDetail datagrid.latte $itemsDetail->getTemplate()' => ['include (expand) $item_detail_params'],
			],
			self::normalized($found),
		);

		$grid = FileSystem::read($directory . '/datagrid.latte');
		self::assertStringContainsString(
			"{var \$item_detail_params = ['item' => \$item, '_form' => \$filter] + \$itemsDetail->getTemplateVariables()}",
			$grid,
		);
		self::assertStringContainsString(
			"{var \$item_detail_params['items_detail_form'] = \$filter['items_detail_form']}",
			$grid,
		);
	}

	public function testTheArgumentsOfEachSiteKind(): void
	{
		$model = $this->model();
		$row = '\\' . $model->getRowClass();
		self::assertSame(
			[
				'column' => ['before' => ['row' => $row, 'item' => 'mixed'], 'after' => [], 'maybe' => []],
				'action' => ['before' => ['item' => 'mixed'], 'after' => ['row' => $row], 'maybe' => []],
				'filter' => [
					'before' => ['filter' => DatagridModel::TYPE_RECEIVER, 'input' => 'mixed'],
					'after' => [],
					'maybe' => [],
				],
				'itemDetail' => [
					'before' => [],
					'after' => ['item' => 'mixed', '_form' => '\Nette\Application\UI\Form'],
					'maybe' => [
						'items_detail_form' => str_replace('Row', 'Utils\ItemDetailForm', $row),
					],
				],
			],
			[
				'column' => $model->argumentsOf(DatagridModel::SITE_COLUMN),
				'action' => $model->argumentsOf(DatagridModel::SITE_ACTION),
				'filter' => $model->argumentsOf(DatagridModel::SITE_FILTER),
				'itemDetail' => $model->argumentsOf(DatagridModel::SITE_ITEM_DETAIL),
			],
		);
	}

	public function testOnlyTheSupportedMajorsHaveAModel(): void
	{
		self::assertNull(DatagridModel::forVersion(null));
		self::assertNull(DatagridModel::forVersion('5.7.8'));
		self::assertSame('Ublaboo\DataGrid\DataGrid', $this->gridOf('6.10.0'));
		self::assertSame('Contributte\Datagrid\Datagrid', $this->gridOf('v7.3.0'));
	}

	private function gridOf(string $version): ?string
	{
		$model = DatagridModel::forVersion($version);

		return $model === null ? null : $model->getGridClass();
	}

	/**
	 * @param array<string, list<string>> $found
	 * @return array<string, list<string>>
	 */
	private static function normalized(array $found): array
	{
		$keys = array_keys($found);
		$values = array_map(static function (array $sources): array {
			sort($sources);

			return $sources;
		}, $found);

		return array_combine($keys, $values);
	}

	private function model(): DatagridModel
	{
		$model = DatagridModel::installed();
		self::assertNotNull($model, sprintf('%s is installed in every profile.', DatagridModel::PACKAGE));

		return $model;
	}

	private function newerThan73(): bool
	{
		return version_compare(
			(string) NetteInstalledVersions::get()->getVersion(DatagridModel::PACKAGE),
			'7.3.0',
			'>=',
		);
	}

	/**
	 * @return ReflectionClass<object>
	 */
	private static function classOf(string $class): ReflectionClass
	{
		self::assertTrue(class_exists($class), $class);

		return new ReflectionClass($class);
	}

	private static function typeName(?ReflectionType $type): string
	{
		return $type instanceof ReflectionNamedType ? $type->getName() : (string) $type;
	}

}
