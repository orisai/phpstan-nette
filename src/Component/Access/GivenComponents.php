<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Access;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Tree\ComponentTreeValueExtension;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use function array_values;
use function implode;
use function is_array;
use function preg_match;

/**
 * Where inside its object the component a method returns is, read from the method's `return`s.
 */
final class GivenComponents
{

	private const DEPTH = 5;

	private CalleeBodies $bodies;

	private Callees $callees;

	private Bindings $bindings;

	public function __construct(Parser $parser, Callees $callees)
	{
		$this->bodies = new CalleeBodies($parser);
		$this->callees = $callees;
		$this->bindings = new Bindings($parser);
	}

	/**
	 * @return list<list<string|null>|null> the path from the object of each component returned, null for one that may be
	 *   no part of the object
	 */
	public function of(Callee $callee, Scope $scope): array
	{
		$file = $callee->getFile();
		if ($scope instanceof DependencyTracker && $file !== null && $file !== $scope->getFile()) {
			$scope->trackValueDependency(ComponentTreeValueExtension::class, $file);
		}

		return $this->paths($callee, 0);
	}

	/**
	 * @return list<list<string|null>|null>
	 */
	private function paths(Callee $callee, int $depth): array
	{
		$file = $callee->getFile();
		if ($file === null || $depth > self::DEPTH) {
			return [null];
		}

		$body = $this->bodies->of($callee, $file);
		if ($body === null) {
			return [null];
		}

		$paths = [];
		$finder = new NodeFinder();
		foreach ($finder->findInstanceOf((array) $body->getStmts(), Return_::class) as $return) {
			// A `return` of a closure in the method gives nothing of the method's own.
			if ($return->expr === null || !$this->bindings->ofFile($file)->isOf($return, $body)) {
				continue;
			}

			foreach ($this->pathsOf($return->expr, $callee, $file, $depth) as $path) {
				$paths[$path === null ? '' : ' ' . implode('-', $path)] = $path;
			}
		}

		return $paths === [] ? [null] : array_values($paths);
	}

	/**
	 * @return list<list<string|null>|null>
	 */
	private function pathsOf(Expr $expr, Callee $callee, string $file, int $depth): array
	{
		if ($depth > self::DEPTH) {
			return [null];
		}

		$depth++;
		if ($expr instanceof Variable) {
			if ($expr->name === 'this') {
				return [[]];
			}

			$bound = $this->bindings->ofFile($file)->of($expr);
			$paths = [];
			foreach (is_array($bound) ? $bound : [] as $value) {
				$paths = [...$paths, ...$this->pathsOf($value, $callee, $file, $depth)];
			}

			return $paths === [] ? [null] : $paths;
		}

		if ($expr instanceof Assign) {
			return $this->pathsOf($expr->expr, $callee, $file, $depth);
		}

		if ($expr instanceof PropertyFetch) {
			return $expr->var instanceof Variable && $expr->var->name === 'this' ? [[null]] : [null];
		}

		if (FileBindings::isElement($expr)) {
			return [null];
		}

		if ($expr instanceof ArrayDimFetch) {
			return $this->below($expr->var, $expr->dim, $callee, $file, $depth);
		}

		if (!$expr instanceof MethodCall || !$expr->name instanceof Identifier) {
			return [null];
		}

		$name = $expr->name->toLowerString();
		$arguments = ActionSites::arguments($expr);
		if ($name === 'getcomponent' || $name === 'offsetget') {
			return $this->below($expr->var, $arguments[0] ?? $arguments['name'] ?? null, $callee, $file, $depth);
		}

		$next = $this->callees->ofNamed($expr, $callee->getClass());
		if ($next !== null && preg_match('~^Nette\\\\~', (string) $next->getDeclaringClass()) !== 1) {
			return $this->paths($next, $depth);
		}

		return preg_match('~^(?:set|add|reset)~', $name) === 1
			? $this->pathsOf($expr->var, $callee, $file, $depth)
			: [null];
	}

	/**
	 * @return list<list<string|null>|null>
	 */
	private function below(Expr $container, ?Expr $name, Callee $callee, string $file, int $depth): array
	{
		$literal = ComponentPath::offsetName($name);
		$names = $literal === null ? [null] : ComponentPath::split($literal);
		$paths = [];
		foreach ($this->pathsOf($container, $callee, $file, $depth) as $path) {
			$paths[] = $path === null ? null : [...$path, ...$names];
		}

		return $paths;
	}

}
