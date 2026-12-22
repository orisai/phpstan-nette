<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Packages\Datagrid;

use OriPhpstan\Nette\Support\NetteInstalledVersions;
use function explode;
use function ltrim;
use function strtolower;

/**
 * The templates of ublaboo/datagrid an application hands a path to, the grid's own include sites rendering them and the
 * arguments those sites pass, for the installed major.
 */
final class DatagridModel
{

	public const PACKAGE = 'ublaboo/datagrid';

	public const SITE_COLUMN = 'column';

	public const SITE_ACTION = 'action';

	public const SITE_FILTER = 'filter';

	public const SITE_ITEM_DETAIL = 'itemDetail';

	/** An argument typed as the class of the object the call binding the file is made on. */
	public const TYPE_RECEIVER = 'receiver';

	public const TEMPLATES_DIRECTORY = 'templates';

	/** The names of the methods `calls()` lists, lower-cased. */
	public const METHOD_NAMES = ['settemplate', 'setitemsdetail'];

	private string $namespace;

	private string $gridClass;

	private function __construct(string $namespace, string $gridClass)
	{
		$this->namespace = $namespace;
		$this->gridClass = $gridClass;
	}

	public static function installed(): ?self
	{
		return self::forVersion(NetteInstalledVersions::get()->getVersion(self::PACKAGE));
	}

	public static function forVersion(?string $version): ?self
	{
		$major = $version === null ? null : explode('.', ltrim($version, 'v'), 2)[0];
		if ($major === '6') {
			return new self('Ublaboo\DataGrid\\', 'Ublaboo\DataGrid\DataGrid');
		}

		if ($major === '7') {
			return new self('Contributte\Datagrid\\', 'Contributte\Datagrid\Datagrid');
		}

		return null;
	}

	public function getGridClass(): string
	{
		return $this->gridClass;
	}

	public function getRowClass(): string
	{
		return $this->namespace . 'Row';
	}

	public function getItemDetailClass(): string
	{
		return $this->namespace . 'Column\ItemDetail';
	}

	/**
	 * The methods taking the path of a template the grid includes, by `Class::method`.
	 *
	 * @return array<string, array{file: int, variables: int|null, parametersCalls: array<string, int>}> the position
	 *         of the path, of the variables passed with it, and the methods of the returned object adding variables
	 *         later with the position of their argument
	 */
	public function calls(): array
	{
		return [
			$this->namespace . 'Column\Column::setTemplate' => ['file' => 0, 'variables' => 1, 'parametersCalls' => []],
			$this->namespace . 'Column\ItemDetail::setTemplate' => [
				'file' => 0,
				'variables' => null,
				'parametersCalls' => [],
			],
			$this->gridClass . '::setItemsDetail' => [
				'file' => 0,
				'variables' => null,
				'parametersCalls' => ['setTemplateParameters' => 0],
			],
			$this->namespace . 'Filter\Filter::setTemplate' => ['file' => 0, 'variables' => null, 'parametersCalls' => []],
		];
	}

	/**
	 * The call of the method of that declaring class, null for one taking no path.
	 *
	 * @return array{key: string, file: int, variables: int|null, parametersCalls: array<string, int>}|null
	 */
	public function callOf(string $declaringClass, string $method): ?array
	{
		foreach ($this->calls() as $key => $call) {
			[$class, $name] = explode('::', $key, 2);
			if (
				strtolower($class) === strtolower(ltrim($declaringClass, '\\'))
				&& strtolower($name) === strtolower($method)
			) {
				return ['key' => $key] + $call;
			}
		}

		return null;
	}

	/**
	 * The include sites a call binds its file to, by the classes the object it is made on may be.
	 *
	 * @param callable(string): bool $receiverIs whether every object the call is made on is of the class
	 * @return list<self::SITE_*>
	 */
	public function sitesOf(string $callKey, callable $receiverIs): array
	{
		if ($callKey === $this->namespace . 'Column\Column::setTemplate') {
			if (
				$receiverIs($this->namespace . 'Column\Action')
				|| $receiverIs($this->namespace . 'Column\MultiAction')
			) {
				return [self::SITE_ACTION];
			}

			$concrete = ['ColumnText', 'ColumnNumber', 'ColumnDateTime', 'ColumnLink', 'ColumnStatus'];
			foreach ($concrete as $column) {
				if ($receiverIs($this->namespace . 'Column\\' . $column)) {
					return [self::SITE_COLUMN];
				}
			}

			return [self::SITE_COLUMN, self::SITE_ACTION];
		}

		if ($callKey === $this->namespace . 'Filter\Filter::setTemplate') {
			return [self::SITE_FILTER];
		}

		return [self::SITE_ITEM_DETAIL];
	}

	/**
	 * The include sites of the grid's templates, by the site kind: the template under the package's
	 * `src/templates/`, the include target expression and the literals the site passes, by name with their type.
	 *
	 * @return array<self::SITE_*, list<array{template: string, target: string, literals: array<string, string>}>>
	 */
	public function sites(): array
	{
		return [
			self::SITE_COLUMN => [
				['template' => 'datagrid.latte', 'target' => '$column->getTemplate()', 'literals' => []],
			],
			self::SITE_ACTION => [
				['template' => 'datagrid.latte', 'target' => '$action->getTemplate()', 'literals' => []],
				['template' => 'column_multi_action.latte', 'target' => '$action->getTemplate()', 'literals' => []],
			],
			self::SITE_FILTER => [
				['template' => 'datagrid.latte', 'target' => '$f->getTemplate()', 'literals' => ['outer' => 'true']],
				[
					'template' => 'datagrid.latte',
					'target' => '$filters[$key]->getTemplate()',
					'literals' => ['outer' => 'false'],
				],
			],
			self::SITE_ITEM_DETAIL => [
				['template' => 'datagrid.latte', 'target' => '$itemsDetail->getTemplate()', 'literals' => []],
			],
		];
	}

	/**
	 * What every site of the kind passes, by name with a PHPDoc type or `TYPE_RECEIVER`; the literals of one site are
	 * in `sites()`.
	 *
	 * @param self::SITE_* $site
	 * @return array{before: array<string, string>, after: array<string, string>, maybe: array<string, string>} the
	 *         names the variables bound with the file override, the names overriding those, and the names passed on
	 *         some renders only
	 */
	public function argumentsOf(string $site): array
	{
		$row = '\\' . $this->getRowClass();
		switch ($site) {
			case self::SITE_COLUMN:
				return ['before' => ['row' => $row, 'item' => 'mixed'], 'after' => [], 'maybe' => []];
			case self::SITE_ACTION:
				return ['before' => ['item' => 'mixed'], 'after' => ['row' => $row], 'maybe' => []];
			case self::SITE_FILTER:
				return [
					'before' => [
						'filter' => self::TYPE_RECEIVER,
						'input' => 'mixed',
					],
					'after' => [],
					'maybe' => [],
				];
			default:
				return [
					'before' => [],
					'after' => ['item' => 'mixed', '_form' => '\Nette\Application\UI\Form'],
					'maybe' => ['items_detail_form' => '\\' . $this->namespace . 'Utils\ItemDetailForm'],
				];
		}
	}

}
