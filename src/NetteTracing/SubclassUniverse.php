<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use OriPhpstan\Trace\Dispatch\CallResolver;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Hierarchy\HierarchyAnswer;
use OriPhpstan\Trace\Summary\MethodSummaries;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PHPStan\Reflection\ClassReflection;
use function array_key_exists;
use function array_keys;
use function array_shift;
use function count;
use function implode;
use function in_array;
use function sort;
use function strtolower;

/**
 * The concrete subclasses of a class the class hierarchy index knows, in either project type; an answer reading them
 * depends on the class's hierarchy value, so a subclass appearing, leaving or changing what it declares moves it.
 *
 * @phpstan-import-type Subclass from HierarchyAnswer
 */
final class SubclassUniverse
{

	private const HELPER_LIMIT = 64;

	private ?Finality $finality;

	private MethodSummaries $summaries;

	/** @var array<string, list<string>|null> */
	private array $withHelpers = [];

	public function __construct(?Finality $finality, MethodSummaries $summaries)
	{
		$this->finality = $finality;
		$this->summaries = $summaries;
	}

	/**
	 * The hierarchy value an answer reading the class's subclasses rests on.
	 *
	 * @return array{string, string}|null null where the index does not answer
	 */
	public function dependency(ClassReflection $class): ?array
	{
		return $this->finality === null ? null : $this->finality->dependency($class, $class->getFileName());
	}

	/**
	 * The class a name stands for: the original of a literal class_alias() of the scanned code, so an alias and its
	 * original share every answer keyed by class name.
	 */
	public function canonical(string $class): string
	{
		return $this->finality === null ? $class : $this->finality->canonicalName($class);
	}

	/**
	 * The value an answer resolving the name rests on.
	 *
	 * @return array{string, string}|null null without the index
	 */
	public function aliasDependency(string $class): ?array
	{
		return $this->finality === null ? null : $this->finality->aliasDependency($class);
	}

	public function isClosedProject(): bool
	{
		return $this->finality !== null && $this->finality->isClosedProject();
	}

	/**
	 * @return array{list<string>, bool}|null the named concrete subclasses, sorted, and whether an anonymous one
	 *   exists; null where the index does not answer (no Finality, a final class, a class not scanned)
	 */
	public function concreteSubclassesOf(ClassReflection $class): ?array
	{
		return $this->select($class, null);
	}

	/**
	 * The concrete subclasses that may answer differently than the class: those declaring one of the methods,
	 * themselves or through a class between, or using a trait the index does not read.
	 *
	 * @param list<string> $methods lowercase
	 * @return array{list<string>, bool}|null
	 */
	public function changingSubclassesOf(ClassReflection $class, array $methods): ?array
	{
		$answer = $this->finality === null ? null : $this->finality->hierarchyOf($class, $class->getFileName());
		if ($answer === null) {
			return null;
		}

		foreach ($answer->getSubclasses() as $subclass) {
			if ($subclass['methods'] !== []) {
				return $this->select($class, $this->withCalledHelpers($class, $methods));
			}
		}

		return $this->select($class, $methods);
	}

	/**
	 * The methods and the ones their bodies, as the class resolves them, call on `$this`, transitively, which a subclass
	 * may override.
	 *
	 * @param list<string> $methods lowercase
	 * @return list<string>|null null where a body is not read or the walk is too long, for every subclass
	 */
	private function withCalledHelpers(ClassReflection $class, array $methods): ?array
	{
		$key = strtolower($class->getName()) . "\0" . implode(',', $methods);
		if (isset($this->withHelpers[$key]) || array_key_exists($key, $this->withHelpers)) {
			return $this->withHelpers[$key];
		}

		$native = $class->getNativeReflection();
		$result = [];
		foreach ($methods as $method) {
			$result[$method] = true;
		}

		$queue = $methods;
		$seen = [];
		while ($queue !== []) {
			$name = array_shift($queue);
			if (isset($seen[$name])) {
				continue;
			}

			$seen[$name] = true;
			$called = count($seen) > self::HELPER_LIMIT ? null : $this->calledOnThis($class, $name);
			if ($called === null) {
				return $this->withHelpers[$key] = null;
			}

			foreach ($called as $callee) {
				$method = $native->getMethod($callee);
				if (!$method->isPrivate() && !$method->isFinal()) {
					$result[strtolower($callee)] = true;
				}

				$queue[] = strtolower($callee);
			}
		}

		return $this->withHelpers[$key] = array_keys($result);
	}

	/**
	 * The methods of the class the body of one of its methods calls on `$this` or `static`, or names in `[$this, 'name']`.
	 *
	 * @return list<string>|null null where the body is not read
	 */
	private function calledOnThis(ClassReflection $class, string $name): ?array
	{
		$native = $class->getNativeReflection();
		if (!$native->hasMethod($name)) {
			return [];
		}

		$method = $native->getMethod($name);
		$file = $method->getFileName();
		$line = $method->getStartLine();
		if ($method->isAbstract() || $file === false || $line === false) {
			return [];
		}

		$node = $this->summaries->methodNode(
			$file,
			$line,
			CallResolver::bodyName($method),
			$method->getDeclaringClass()->getName(),
		);
		if ($node === null) {
			return null; // @codeCoverageIgnore the summaries name every method of a file but two of one name on one line
		}

		$called = [];
		foreach ((new NodeFinder())->find($node->stmts ?? [], static fn (Node $node): bool => true) as $found) {
			$callee = self::calleeOnThis($found);
			if ($callee !== null && $native->hasMethod($callee)) {
				$called[] = $callee;
			}
		}

		return $called;
	}

	private static function calleeOnThis(Node $node): ?string
	{
		if (
			($node instanceof MethodCall || $node instanceof NullsafeMethodCall)
			&& $node->var instanceof Variable
			&& $node->var->name === 'this'
			&& $node->name instanceof Identifier
		) {
			return $node->name->toString();
		}

		if (
			$node instanceof StaticCall
			&& $node->class instanceof Name
			&& $node->class->toLowerString() === 'static'
			&& $node->name instanceof Identifier
		) {
			return $node->name->toString();
		}

		if (
			$node instanceof Array_
			&& count($node->items) === 2
			&& $node->items[0]->value instanceof Variable
			&& $node->items[0]->value->name === 'this'
			&& $node->items[1]->value instanceof String_
		) {
			return $node->items[1]->value->value;
		}

		return null;
	}

	/**
	 * @param list<string>|null $methods
	 * @return array{list<string>, bool}|null
	 */
	private function select(ClassReflection $class, ?array $methods): ?array
	{
		$answer = $this->finality === null ? null : $this->finality->hierarchyOf($class, $class->getFileName());
		if ($answer === null) {
			return null;
		}

		$byName = [];
		foreach ($answer->getSubclasses() as $subclass) {
			$byName[strtolower($subclass['name'])] = $subclass;
		}

		$names = [];
		$anonymous = false;
		foreach ($answer->getConcreteSubclasses() as $subclass) {
			if ($methods !== null && !$this->changes($subclass, $byName, $methods)) {
				continue;
			}

			if ($subclass['name'] === 'class@anonymous') {
				$anonymous = true;
			} else {
				$names[] = $subclass['name'];
			}
		}

		sort($names);

		return [$names, $anonymous];
	}

	/**
	 * @param Subclass $subclass
	 * @param array<string, Subclass> $byName
	 * @param list<string> $methods
	 */
	private function changes(array $subclass, array $byName, array $methods): bool
	{
		$seen = [];
		$current = $subclass;
		while ($current !== null) {
			if ($current['foreignTraits'] !== []) {
				return true;
			}

			foreach ($current['methods'] as $method => $_) {
				if (in_array($method, $methods, true)) {
					return true;
				}
			}

			$parent = $current['parent'] === null ? null : strtolower($this->canonical($current['parent']));
			if ($parent === null || isset($seen[$parent])) {
				return false;
			}

			$seen[$parent] = true;
			$current = $byName[$parent] ?? null;
		}

		return false;
	}

}
