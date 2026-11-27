<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\Forms\Container as NetteContainer;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Analyzer\AnalyzerStackFactory;
use OriPhpstan\Nette\Forms\Analyzer\FormShapeAnalyzer;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Graph\ClosureScope;
use OriPhpstan\Nette\Forms\Inference\EnclosingFunctionLikeLocator;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\ShapePath;
use OriPhpstan\Nette\Forms\Shapes\ShapeSelection;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Type\ObjectType;
use function is_string;
use function spl_object_id;

final class ComponentClassResolver
{

	private ComponentConstructionLocator $locator;

	private EnclosingFunctionLikeLocator $records;

	private FormShapeAnalyzer $analyzer;

	/** @var array<string, FormShape|false> */
	private array $shapes = [];

	private ShapeSelection $selection;

	/**
	 * @param list<string> $analysedPaths the config's declared paths, shared by every consumer of the
	 * one FormShapeCache (see AnalyzerStackFactory)
	 */
	public function __construct(
		FormShapeCache $cache,
		ControlAnnotationValueTypeReader $catalogReader,
		Parser $richParser,
		ShapeSelection $selection,
		array $analysedPaths = []
	)
	{
		$this->selection = $selection;
		$this->locator = new ComponentConstructionLocator();
		$this->records = new EnclosingFunctionLikeLocator();
		$this->analyzer = AnalyzerStackFactory::build($catalogReader, $cache, $richParser, $analysedPaths);
	}

	public function clear(): void
	{
		$this->shapes = [];
	}

	public function resolveComponentClass(Class_ $ownerClass, string $componentName, Scope $scope): ?string
	{
		$shape = $this->shapeOf($ownerClass, $componentName, $scope);

		return $shape === null ? null : $shape->getClassName();
	}

	public function resolveChildClass(
		Class_ $ownerClass,
		string $componentName,
		string $childName,
		Scope $scope
	): ?string
	{
		$shape = $this->shapeOf($ownerClass, $componentName, $scope);

		return $shape === null ? null : $this->lookupChild($shape, $childName);
	}

	public function resolveOwnChildClass(Class_ $ownerClass, string $childName, Scope $scope): ?string
	{
		$shape = $this->ownShapeOf($ownerClass, $scope);

		return $shape === null ? null : $this->lookupChild($shape, $childName);
	}

	/**
	 * $childName is a component PATH, not necessarily a single name - $this['form']['a-b'] is the
	 * same runtime lookup as $this['form']['a']['b'], so the shared ShapePath walk descends the
	 * intermediate segments before the leaf is read off a channel. A walk that cannot reach a leaf
	 * (or a leaf in neither channel) is null, which leaves the caller on the native stub's answer.
	 */
	private function lookupChild(FormShape $shape, string $childName): ?string
	{
		$walk = ShapePath::walk($shape, ComponentPath::split($childName));
		if (!$walk->isLeaf()) {
			return null;
		}

		$leafShape = $walk->getShape();
		$leaf = $walk->getSegment();

		$containers = $leafShape->getContainers();
		if (isset($containers[$leaf])) {
			return $containers[$leaf]->getClassName();
		}

		$slots = $leafShape->getSlots();
		if (isset($slots[$leaf])) {
			return $slots[$leaf]->getControlClass();
		}

		return null;
	}

	private function shapeOf(Class_ $ownerClass, string $componentName, Scope $scope): ?FormShape
	{
		$key = (isset($ownerClass->namespacedName) ? $ownerClass->namespacedName->toString() : (string) spl_object_id(
			$ownerClass,
		)) . '#' . $componentName;
		if (!isset($this->shapes[$key])) {
			$this->shapes[$key] = $this->compute($ownerClass, $componentName, $scope) ?? false;
		}

		$indexed = $this->shapes[$key] === false ? null : $this->shapes[$key];

		return isset($ownerClass->namespacedName)
			? $this->selection->component($ownerClass->namespacedName->toString(), $componentName, $indexed)
			: $indexed;
	}

	private function compute(Class_ $ownerClass, string $componentName, Scope $scope): ?FormShape
	{
		$factory = $this->locator->locate($ownerClass, $componentName);
		if ($factory === null) {
			return null;
		}

		$formExprs = $this->returnedExprs($factory);
		if ($formExprs === null) {
			return null;
		}

		$shape = null;
		foreach ($formExprs as $formExpr) {
			$arm = $this->analyzer->analyzeFormValue(
				$formExpr,
				$factory,
				$this->records->taggedRecords($factory, $scope),
				$scope,
			);
			if ($arm->getClassName() === null || ($shape !== null && $shape->getClassName() !== $arm->getClassName())) {
				return null;
			}

			$shape = $shape === null ? $arm : $shape->joinBranch($arm);
		}

		return $shape;
	}

	private function ownShapeOf(Class_ $ownerClass, Scope $scope): ?FormShape
	{
		$key = (isset($ownerClass->namespacedName) ? $ownerClass->namespacedName->toString() : (string) spl_object_id(
			$ownerClass,
		)) . '#$self';
		if (!isset($this->shapes[$key])) {
			$this->shapes[$key] = $this->computeOwn($ownerClass, $scope) ?? false;
		}

		$indexed = $this->shapes[$key] === false ? null : $this->shapes[$key];

		return isset($ownerClass->namespacedName)
			? $this->selection->own($ownerClass->namespacedName->toString(), $indexed)
			: $indexed;
	}

	private function computeOwn(Class_ $ownerClass, Scope $scope): ?FormShape
	{
		$ctor = $ownerClass->getMethod('__construct');
		if ($ctor === null) {
			return null;
		}

		$thisExpr = new Variable('this');
		if (!(new ObjectType(NetteContainer::class))->isSuperTypeOf($scope->getType($thisExpr))->yes()) {
			return null;
		}

		$shape = $this->analyzer->analyzeFormValue(
			$thisExpr,
			$ctor,
			$this->records->taggedRecords($ctor, $scope),
			$scope,
		);

		return $shape->getClassName() === null ? null : $shape;
	}

	/**
	 * Every return of the factory giving a component, one in a closure in it not being one; null where one returns no
	 * local variable.
	 *
	 * @return non-empty-list<Variable>|null
	 */
	private function returnedExprs(FunctionLike $factory): ?array
	{
		$inner = ClosureScope::innerNodeIds($factory->getStmts() ?? []);
		$exprs = [];
		foreach ((new NodeFinder())->findInstanceOf($factory->getStmts() ?? [], Return_::class) as $return) {
			if (
				isset($inner[spl_object_id($return)])
				|| $return->expr === null
				|| ($return->expr instanceof ConstFetch && $return->expr->name->toLowerString() === 'null')
			) {
				continue;
			}

			if (!$return->expr instanceof Variable || !is_string($return->expr->name)) {
				return null;
			}

			$exprs[] = $return->expr;
		}

		return $exprs === [] ? null : $exprs;
	}

}
