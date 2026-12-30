<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Component\Tree\ComponentTreeValueExtension;
use OriPhpstan\Nette\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp\Coalesce;
use PhpParser\Node\Expr\AssignRef;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Reflection\ReflectionProvider;
use function is_array;
use function strtolower;

/**
 * The types of the sites the file's facts name; the last entry of one types the items of the same expression.
 *
 * @phpstan-type TypedSite array{string, list<string>|string|null, bool, string, 4?: array{string, list<string>|string|null, bool}}
 * @phpstan-import-type Profile from ClassProfiles
 * @phpstan-import-type MethodSummary from ComponentAdds
 *
 * @implements Collector<Expr, TypedSite>
 */
final class TypedAddsSiteCollector implements Collector
{

	private TypedAddSites $sites;

	private ComponentAdds $adds;

	private ReflectionProvider $reflectionProvider;

	private bool $enabled;

	private ?ComponentAdds $local = null;

	private ?string $analysed = null;

	/** @var array<string, Profile> */
	private array $profiles = [];

	/** @var array<string, array<string, MethodSummary>> */
	private array $summaries = [];

	public function __construct(
		TypedAddSites $sites,
		ComponentAdds $adds,
		ReflectionProvider $reflectionProvider,
		bool $enabled
	)
	{
		$this->sites = $sites;
		$this->adds = $adds;
		$this->reflectionProvider = $reflectionProvider;
		$this->enabled = $enabled;
	}

	public function getNodeType(): string
	{
		return Expr::class;
	}

	/**
	 * @param Expr $node
	 * @return TypedSite|null
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		if (!$this->enabled || !$this->sites->expectsAny() || $scope->isInTrait()) {
			return null;
		}

		// The receiver of an element write is an assignment's target, which PHPStan types but visits as no expression.
		if (
			($node instanceof Assign || $node instanceof AssignRef || $node instanceof Coalesce)
			&& $node->var instanceof ArrayDimFetch
		) {
			$node = $node->var->var;
		}

		$key = $this->sites->wanted($scope->getFile(), $node);
		$itemsKey = $this->sites->wantsItems($scope->getFile(), $node);
		if ($key === null && $itemsKey === null) {
			return null;
		}

		if ($this->analysed !== $scope->getFile()) {
			$this->analysed = $scope->getFile();
			$this->local = null;
		}

		$local = $this->local ??= $this->adds->local();
		$type = $scope->getType($node);
		$items = null;
		if ($itemsKey !== null) {
			$itemType = $type->getIterableValueType();
			$items = [
				$itemsKey,
				TypedAddSites::describe($node, $itemType, $scope, $local, true),
				TypedAddSites::mayBeComponent($itemType),
			];
		}

		if ($key === null) {
			$classes = null;
		} elseif ($this->sites->namesClass($key) && !$type->isString()->no()) {
			// A class string names its class; any other string any class.
			$classes = $type->isClassString()->yes()
				? TypedAddSites::describe($node, $type->getClassStringObjectType(), $scope, $local)
				: TypedAddSites::OBJECT;
		} else {
			$classes = TypedAddSites::describe($node, $type, $scope, $local);
		}

		foreach ($local->bodiesRead() as $bodyFile) {
			$scope->trackValueDependency(ComponentTreeValueExtension::class, $bodyFile);
		}

		$profiles = [];
		$summaries = [];
		foreach (is_array($classes) ? $classes : [] as $class) {
			foreach ($this->sites->methodsAt((string) $key) as $method) {
				$summary = $this->summaries[$class][strtolower($method)] ??= $this->summaryOf($class, $method);
				$summaries[$class][strtolower($method)] = $summary;
			}
		}

		foreach ($summaries as $methods) {
			foreach ($methods as $summary) {
				foreach ($summary as [, $parameters]) {
					foreach ($parameters ?? [] as [, , , $accepts]) {
						foreach (is_array($accepts) ? $accepts : [] as $class) {
							if ($class === ClassProfiles::CALLABLE) {
								continue;
							}

							$this->profile($class, $profiles);
						}
					}
				}
			}
		}

		foreach ([$classes, $items[1] ?? null] as $named) {
			foreach (is_array($named) ? $named : [] as $class) {
				$this->profile($class, $profiles);
			}
		}

		$packed = $profiles === [] && $summaries === [] ? '' : Packed::pack([$profiles, $summaries]);
		if ($key === null) {
			return SentText::encode([...$items, $packed]);
		}

		$typed = [$key, $classes, TypedAddSites::mayBeComponent($type), $packed];
		if ($items !== null) {
			$typed[] = $items;
		}

		return SentText::encode($typed);
	}

	/**
	 * @param array<string, Profile> $profiles
	 */
	private function profile(string $className, array &$profiles): void
	{
		if ($this->sites->profiles($className)) {
			$profiles[$className] = $this->profiles[$className] ??= ClassProfiles::of(
				$this->reflectionProvider,
				$className,
			);
		}
	}

	/**
	 * @return MethodSummary
	 */
	private function summaryOf(string $className, string $method): array
	{
		$this->local ??= $this->adds->local();
		$profiles = [];

		return $this->local->methodSummary($className, $method, $profiles);
	}

}
