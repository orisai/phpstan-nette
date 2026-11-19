<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use OriPhpstan\Nette\Tracing\Summary\BodyCollector;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use OriPhpstan\Nette\Tracing\Summary\MethodSummary;
use OriPhpstan\Nette\Tracing\VendorBoundary;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use function array_shift;
use function assert;
use function count;
use function in_array;
use function preg_match;
use function spl_object_id;
use function strtolower;

// The callbacks a class wires to the form and button events nette/application fires while it processes a signal
// (`$form->onSuccess[] = [$this, 'saved']`, `$button->onClick[] = function () {…}`), and to an event of another object
// (`$grid->onReload[] = function () {…}`, a component its factory creates, whose signal may fire it in the same
// request), read by one pass over each body of the class: its own and inherited first-party methods, the private ones
// of its ancestors, and the overridden ones a `parent::` call of them reaches.
/**
 * @phpstan-type Collected array{targets: list<array{string, bool}>, closures: list<array{Closure|ArrowFunction, bool}>, parents: list<string>}
 *
 * @implements BodyCollector<Collected>
 */
final class SignalWiring implements BodyCollector
{

	private const EVENT_PROPERTIES = ['onSuccess', 'onSubmit', 'onError', 'onValidate', 'onClick'];

	private ReflectionProvider $reflectionProvider;

	private MethodSummaries $summaries;

	private VendorBoundary $boundary;

	public function __construct(
		ReflectionProvider $reflectionProvider,
		MethodSummaries $summaries,
		VendorBoundary $boundary
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->summaries = $summaries;
		$this->boundary = $boundary;
	}

	public function id(): string
	{
		return self::class;
	}

	/**
	 * @return Collected
	 */
	public function collect(MethodSummary $summary): array
	{
		$collected = ['targets' => [], 'closures' => [], 'parents' => []];
		foreach ($summary->getLeaves() as [$stmt, $conditional]) {
			if (!$stmt instanceof Expression || !$stmt->expr instanceof Assign) {
				continue;
			}

			$target = $stmt->expr->var;
			if (
				!$target instanceof ArrayDimFetch
				|| $target->dim !== null
				|| !$target->var instanceof PropertyFetch
				|| !$target->var->name instanceof Identifier
				|| !self::isEvent($target->var)
			) {
				continue;
			}

			$handler = $stmt->expr->expr;
			if ($handler instanceof Closure || $handler instanceof ArrowFunction) {
				$collected['closures'][] = [$handler, $conditional];
			} elseif ($handler instanceof Array_ && count($handler->items) === 2) {
				[$object, $method] = $handler->items;
				if (
					$object->value instanceof Variable
					&& $object->value->name === 'this'
					&& $method->value instanceof String_
				) {
					$collected['targets'][] = [$method->value->value, $conditional];
				}
			}
		}

		foreach ($summary->getAllCalls() as $call) {
			if (
				$call instanceof StaticCall
				&& $call->class instanceof Name
				&& strtolower($call->class->toString()) === 'parent'
				&& $call->name instanceof Identifier
			) {
				$collected['parents'][] = $call->name->toString();
			}
		}

		return $collected;
	}

	private static function isEvent(PropertyFetch $event): bool
	{
		assert($event->name instanceof Identifier);
		$name = $event->name->toString();
		if (in_array($name, self::EVENT_PROPERTIES, true)) {
			return true;
		}

		return preg_match('~^on[A-Z]~', $name) === 1
			&& !($event->var instanceof Variable && $event->var->name === 'this');
	}

	/**
	 * @return array{targets: list<string>, closures: list<array{node: Closure|ArrowFunction, conditional: bool, file: string, declaringClass: ClassReflection}>}
	 */
	public function of(ClassReflection $class): array
	{
		$wired = ['targets' => [], 'closures' => []];
		$entry = $class->getNativeReflection();
		$queue = [];
		for ($current = $entry; $current !== false; $current = $current->getParentClass()) {
			$file = $current->getFileName();
			if ($file === false || !$this->boundary->isFirstParty($file)) {
				continue;
			}

			foreach ($current->getMethods() as $method) {
				if (
					$method->getDeclaringClass()->getName() === $current->getName()
					&& (
						$current === $entry
						|| $method->isPrivate()
						|| $entry->getMethod($method->getName())->getDeclaringClass()->getName() === $current->getName()
					)
				) {
					$queue[] = $method;
				}
			}
		}

		$seen = [];
		while ($queue !== []) {
			$method = array_shift($queue);
			$file = $method->getFileName();
			$line = $method->getStartLine();
			if ($file === false || $line === false || !$this->boundary->isFirstParty($file)) {
				continue;
			}

			$node = $this->summaries->methodNodesByLine($file)[$line] ?? null;
			if ($node === null || isset($seen[spl_object_id($node)])) {
				continue;
			}

			$seen[spl_object_id($node)] = true;
			$declaring = $method->getDeclaringClass()->getName();
			$declaringClass = $this->reflectionProvider->hasClass($declaring)
				? $this->reflectionProvider->getClass($declaring)
				: $class;
			$collected = $this->summaries->collected($this, $node);
			foreach ($collected['targets'] as [$name]) {
				$wired['targets'][] = $name;
			}

			foreach ($collected['closures'] as [$closure, $conditional]) {
				$wired['closures'][] = [
					'node' => $closure,
					'conditional' => $conditional,
					'file' => $file,
					'declaringClass' => $declaringClass,
				];
			}

			$parent = $method->getDeclaringClass()->getParentClass();
			foreach ($collected['parents'] as $name) {
				if ($parent !== false && $parent->hasMethod($name)) {
					$queue[] = $parent->getMethod($name);
				}
			}
		}

		return $wired;
	}

}
