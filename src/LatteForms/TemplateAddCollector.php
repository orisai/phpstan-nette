<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use Nette\ComponentModel\Container;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Graph\RegisteringMethodName;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Type\ObjectType;
use function explode;
use function strtolower;

/**
 * Collects the names a template itself adds to a container, by an add method or an offset.
 *
 * @template TNode of Assign|MethodCall
 * @implements Collector<TNode, array{string, list<string>|null}>
 */
final class TemplateAddCollector implements Collector
{

	private LatteUniverse $universe;

	/** @var class-string<TNode> */
	private string $nodeType;

	private bool $enabled;

	/**
	 * @param class-string<TNode> $nodeType the node of a write this instance collects
	 */
	public function __construct(ConfigurationGuard $guard, LatteUniverse $universe, string $nodeType)
	{
		$this->universe = $universe;
		$this->nodeType = $nodeType;
		$this->enabled = $guard->isBridgeEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return $this->nodeType;
	}

	/**
	 * @return array{string, list<string>|null}|null template and the segments of the names, null for a name of no constant
	 */
	public function processNode(Node $node, Scope $scope): ?array
	{
		if (!$this->enabled || !TemplatePath::is($scope->getFile())) {
			return null;
		}

		$write = self::write($node);
		if (
			$write === null
			|| (new ObjectType(Container::class))->isSuperTypeOf($scope->getType($write[0]))->no()
		) {
			return null;
		}

		$names = $write[1] === null ? [] : $scope->getType($write[1])->getConstantStrings();
		$segments = [];
		foreach ($names as $name) {
			$segments = [...$segments, ...explode('-', $name->getValue())];
		}

		return SentText::encode([
			$this->universe->relativePath($scope->getFile()),
			$segments === [] ? null : $segments,
		]);
	}

	/**
	 * @return array{Expr, Expr|null}|null the container and the name
	 */
	private static function write(Node $node): ?array
	{
		if ($node instanceof Assign) {
			return $node->var instanceof ArrayDimFetch ? [$node->var->var, $node->var->dim] : null;
		}

		if (
			!$node instanceof MethodCall
			|| !$node->name instanceof Identifier
			|| $node->isPartialFunctionApplication()
		) {
			return null;
		}

		$method = $node->name->toString();
		if (!RegisteringMethodName::matches($method)) {
			return null;
		}

		$args = $node->getArgs();

		return [$node->var, $args[strtolower($method) === 'addcomponent' ? 1 : 0]->value ?? null];
	}

}
