<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Inference;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Container as NetteContainer;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Rule\Effects\Bodies;
use OriPhpstan\Nette\Forms\Rule\Effects\Selection;
use OriPhpstan\Nette\Forms\Rule\ReadPoint;
use OriPhpstan\Trace\Hierarchy\Finality;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use Throwable;
use function array_key_first;
use function count;
use function strncmp;
use function strtolower;

// The children the code holding a read adds under a name to the read's receiver (the same expression): the method,
// function or script top level enclosing it, its closures included, with an add method of a literal name
// (`$c->addSelect('x')`), `$c->addComponent(new C(), 'x')` or a write `$c['x'] = new C()`. A read an add certainly made
// exist (ReadPoint) on a container the trace cannot establish is the join of their classes, the add method's declared
// return on the read's receiver class (else a forms container's; an add neither declares is on another kind of
// object), and nothing where one of them is not a component class.
final class VisibleAdds
{

	private Parser $parser;

	/** @var array<string, array<string, list<array{string, string|null}>>> */
	private array $adds = [];

	/** @var array<string, array<Node>> */
	private array $bodies = [];

	private ?Finality $finality;

	public function __construct(Parser $parser, ?Finality $finality = null)
	{
		$this->parser = $parser;
		$this->finality = $finality;
	}

	public function typeOf(Expr $read, Expr $receiverExpr, string $name, Type $receiver, Scope $scope): ?Type
	{
		$file = $scope->getFile();
		try {
			$ast = $this->parser->parseFile($file);
		} catch (Throwable $e) {
			return null;
		}

		[$key, $root] = $this->root($file, $ast, $receiverExpr->getStartFilePos());

		$final = ReadPoint::finality($this->finality, $scope);
		if (!ReadPoint::addedBefore($ast, $read, $receiverExpr, $name, null, $final)) {
			$closure = self::innermostClosure($root, $read->getStartFilePos());
			if (
				$closure === null
				|| !ReadPoint::addedBefore($closure->stmts, $read, $receiverExpr, $name, null, $final)
			) {
				return null;
			}
		}

		$type = $this->joined(
			$this->addsIn($file . "\0" . $key, $root)[self::printed($receiverExpr) . "\0" . $name] ?? [],
			$receiver,
			$scope,
		);

		return $type === false ? null : $type;
	}

	// The statements of the closure holding the read run in one call: an add among them before the read made the name
	// exist on its receiver, whatever the closure is handed or captures.

	/**
	 * @param array<Node> $root
	 */
	private static function innermostClosure(array $root, int $position): ?Closure
	{
		$body = count($root) === 1 ? $root[array_key_first($root)] : null;
		if ($body instanceof Closure) {
			return Selection::innermostClosure(Bodies::ofFunction($body), $position) ?? $body;
		}

		$facts = $body instanceof ClassMethod || $body instanceof Function_
			? Bodies::ofFunction($body)
			: Bodies::ofStatements($root);

		return $facts === null ? null : Selection::innermostClosure($facts, $position);
	}

	private static function printed(Expr $expr): string
	{
		return (new Standard())->prettyPrintExpr($expr);
	}

	/**
	 * @param list<array{string, string|null}> $adds
	 * @return Type|false|null
	 */
	private function joined(array $adds, Type $receiver, Scope $scope)
	{
		$container = new ObjectType(NetteContainer::class);
		$component = new ObjectType(IComponent::class);
		$types = [];
		foreach ($adds as [$method, $class]) {
			if ($class !== null) {
				$type = new ObjectType($class);
			} else {
				$owner = $receiver->hasMethod($method)->yes() ? $receiver : $container;
				if (!$owner->hasMethod($method)->yes()) {
					continue;
				}

				$type = TypeCombinator::removeNull(
					$owner->getMethod($method, $scope)->getVariants()[0]->getReturnType(),
				);
			}

			if (count($type->getObjectClassNames()) !== 1 || !$component->isSuperTypeOf($type)->yes()) {
				return null;
			}

			$types[] = $type;
		}

		return $types === [] ? false : TypeCombinator::union(...$types);
	}

	/**
	 * @param array<Node> $root
	 * @return array<string, list<array{string, string|null}>>
	 */
	private function addsIn(string $key, array $root): array
	{
		if (isset($this->adds[$key])) {
			return $this->adds[$key];
		}

		$adds = [];
		foreach ((new NodeFinder())->find($root, static fn (Node $node): bool => $node instanceof MethodCall
			|| $node instanceof NullsafeMethodCall
			|| $node instanceof Assign) as $node) {
			if ($node instanceof Assign) {
				if (
					$node->var instanceof ArrayDimFetch
					&& ComponentPath::offsetName($node->var->dim) !== null
					&& $node->expr instanceof New_
					&& $node->expr->class instanceof Name
				) {
					$adds[self::printed($node->var->var) . "\0" . ComponentPath::offsetName($node->var->dim)][] = [
						'',
						$node->expr->class->toString(),
					];
				}

				continue;
			}

			if (
				!($node instanceof MethodCall || $node instanceof NullsafeMethodCall)
				|| !$node->name instanceof Identifier
				|| $node->isFirstClassCallable()
			) {
				continue;
			}

			$method = $node->name->toString();
			$args = $node->getArgs();
			if (strtolower($method) === 'addcomponent') {
				if (
					isset($args[0], $args[1])
					&& $args[1]->value instanceof String_
					&& $args[0]->value instanceof New_
					&& $args[0]->value->class instanceof Name
				) {
					$adds[self::printed($node->var) . "\0" . $args[1]->value->value][] = [
						$method,
						$args[0]->value->class->toString(),
					];
				}

				continue;
			}

			if (strncmp(strtolower($method), 'add', 3) === 0 && isset($args[0]) && $args[0]->value instanceof String_) {
				$adds[self::printed($node->var) . "\0" . $args[0]->value->value][] = [$method, null];
			}
		}

		return $this->adds[$key] = $adds;
	}

	/**
	 * @param array<Node> $ast
	 * @return array{string, array<Node>}
	 */
	private function root(string $file, array $ast, int $position): array
	{
		$this->bodies[$file] ??= (new NodeFinder())->find(
			$ast,
			static fn (Node $node): bool => $node instanceof ClassMethod || $node instanceof Function_,
		);
		foreach ($this->bodies[$file] as $body) {
			if ($body->getStartFilePos() <= $position && $body->getEndFilePos() >= $position) {
				return [(string) $body->getStartFilePos(), [$body]];
			}
		}

		// A closure of a constant expression (PHP 8.5) the file declares: a property default, a class constant.
		$facts = Bodies::ofStatements($ast);
		foreach ($facts === null ? [] : $facts->declarations() as $declaration) {
			$node = $declaration->getNode();
			if (
				$declaration->getConstantExpression() !== null
				&& $node instanceof Closure
				&& $node->getStartFilePos() <= $position
				&& $node->getEndFilePos() >= $position
			) {
				return [(string) $node->getStartFilePos(), [$node]];
			}
		}

		$top = [];
		foreach ($ast as $stmt) {
			foreach ($stmt instanceof Namespace_ ? $stmt->stmts : [$stmt] as $inner) {
				if (!$inner instanceof ClassLike && !$inner instanceof Function_) {
					$top[] = $inner;
				}
			}
		}

		return ['script', $top];
	}

}
