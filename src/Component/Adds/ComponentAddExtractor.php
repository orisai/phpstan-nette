<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component\Adds;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Tree\ComponentRemovals;
use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\StaticVar;
use PhpParser\Node\Stmt\Catch_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\Node\UnionType;
use PhpParser\Node\VarLikeIdentifier;
use ReflectionFunction;
use SplObjectStorage;
use function array_filter;
use function array_keys;
use function array_pop;
use function array_reverse;
use function array_slice;
use function array_values;
use function count;
use function function_exists;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function serialize;
use function spl_object_id;
use function strncmp;
use function strpos;
use function strrpos;
use function strtolower;
use function substr;

/**
 * @phpstan-type Receiver array{string|null, string, list<list<string>>, array{string, int}|null, list<array{string, int}>}
 * @phpstan-type PropertyWrite array{string|null, string, self::WRITE_*, list<list<string>>, int, array{string, int}|null}
 * @phpstan-type References array{array<string, true>, array<string, array<string, true>>, list<array{string, string, list<list<string>>, string|null}>, array<string, true>}
 * @phpstan-import-type AddData from ComponentAdd
 * @phpstan-import-type Declaration from DeclaredHierarchy
 */
// The facts ComponentAddIndex keeps of one file's syntax tree.
final class ComponentAddExtractor
{

	// The assignments followed back from a value; the hops of one expression (a call chain, a property, an element) are
	// not counted, as the expression bounds them.
	private const MAX_DEPTH = 6;

	private const MAX_ORIGIN = 32;

	// The array functions taking a callback: the callback's argument, and for each of its parameters the argument whose
	// elements it takes.
	private const CALLBACKS = [
		'array_map' => [0, [0 => 1]],
		'array_filter' => [1, [0 => 0]],
		'array_walk' => [1, [0 => 0]],
		'array_walk_recursive' => [1, [0 => 0]],
		'array_reduce' => [1, [1 => 0]],
		'usort' => [1, [0 => 0, 1 => 0]],
		'uasort' => [1, [0 => 0, 1 => 0]],
	];

	// A marker of func_get_args()'s array, whose elements are what follows it; never part of a fact.
	private const ARGUMENTS = 'args';

	// The origins a value may have; beyond them it is unknown, which keeps a value reassigned in a loop of calls from
	// growing a set of chains of every length.
	private const MAX_ORIGINS = 16;

	private const SELF = "\0self";

	private const MAX_EVIDENCE = 64;

	// What a write gives a property (propertyWrites()): the value, a value of an element, something the syntax cannot
	// judge for either, or the argument of a call that may take it by reference.
	public const WRITE_VALUE = 'value';

	public const WRITE_ELEMENT = 'element';

	public const WRITE_UNKNOWN = 'unknown';

	public const WRITE_UNKNOWN_ELEMENT = 'unknown-element';

	public const WRITE_ARGUMENT = 'argument';

	public const WRITE_ELEMENT_ARGUMENT = 'element-argument';

	// The PHPDoc type names no object can be.
	private const SCALAR_DOC_TYPES = [
		'array',
		'list',
		'non-empty-array',
		'non-empty-list',
		'string',
		'non-empty-string',
		'non-falsy-string',
		'truthy-string',
		'numeric-string',
		'literal-string',
		'lowercase-string',
		'uppercase-string',
		'class-string',
		'interface-string',
		'trait-string',
		'enum-string',
		'callable-string',
		'int',
		'integer',
		'positive-int',
		'negative-int',
		'non-negative-int',
		'non-positive-int',
		'non-zero-int',
		'int-mask',
		'int-mask-of',
		'float',
		'double',
		'number',
		'numeric',
		'bool',
		'boolean',
		'true',
		'false',
		'null',
		'scalar',
		'array-key',
		'mixed',
		'resource',
		'void',
		'never',
		'min',
		'max',
	];

	// The functions taking an array by reference that only reorder it, remove from it or move its pointer; array_splice()
	// writes its replacement as elements.
	private const REORDERING = [
		'sort',
		'rsort',
		'usort',
		'uasort',
		'uksort',
		'ksort',
		'krsort',
		'asort',
		'arsort',
		'natsort',
		'natcasesort',
		'shuffle',
		'array_multisort',
		'array_pop',
		'array_shift',
		'array_splice',
		'reset',
		'end',
		'next',
		'prev',
	];

	/** @var array<string, true> */
	private array $replaced;

	/** @var list<AddData> */
	private array $adds = [];

	/** @var array<string, int> */
	private array $seen = [];

	/** @var list<Declaration> */
	private array $declarations = [];

	/** @var SplObjectStorage<AddContext, array{array<string, list<Node>>, array<string, true>|true}> */
	private SplObjectStorage $memo;

	/** @var array<string, list<list<string>>> */
	private array $variables = [];

	/** @var array<int, true> */
	private array $targets = [];

	private bool $siting = false;

	/** @var list<list<list<string>>> */
	private array $sites = [];

	// The variables whose origins are being followed.

	/** @var array<string, true> */
	private array $following = [];

	/** @var array<int, true> */
	private array $widening = [];

	/** @var array<int, array{AddContext, string}> */
	private array $evidence = [];

	private bool $evidencing = false;

	/** @var References */
	private array $references = [[], [], [], []];

	/** @var array<string, Receiver>|null */
	private ?array $receivers = null;

	/** @var array<int, array{array<int, Expr>, AddContext}> the closures a callback of an array function is */
	private array $callbacks = [];

	private ?string $written = null;

	/** @var list<PropertyWrite> */
	private array $writes = [];

	// With sites, also the positions of the expressions each fact was read from, where PHPStan's types of them may
	// refine it (TypedAddSites), and the facts a site of which calls a method on what a call, a property or an element
	// gives, which PHPStan may type as `mixed` of a component (TypedAddSites::COMPONENT_MIXED).

	/**
	 * @param array<string, true> $replaced the methods a model replaces (ModelledMembers::replaced()), never read
	 */
	public function __construct(array $replaced = [])
	{
		$this->replaced = $replaced;
	}

	/**
	 * @param array<Node> $ast
	 * @return array{list<AddData>, list<Declaration>, list<list<list<string>>>, array<int, true>, References}
	 */
	public function extract(array $ast, bool $sites = false): array
	{
		$this->references = [[], [], [], []];
		$this->adds = [];
		$this->seen = [];
		$this->declarations = [];
		$this->memo = new SplObjectStorage();
		$this->variables = [];
		$this->targets = [];
		$this->siting = $sites;
		$this->sites = [];
		$this->widening = [];
		$this->evidence = [];
		$this->callbacks = [];
		$this->walk(
			$ast,
			new AddContext(
				null,
				false,
				false,
				'{main}',
				null,
				$ast,
				false,
				$sites && UntypedScope::isTypedScript($ast),
			),
		);

		return [$this->adds, $this->declarations, $this->sites, $this->widening, $this->references];
	}

	// The variables a removal (ComponentRemovalCollector) acts through or names its child or its object by, by their
	// position (TypedAddSites::key()): the class and the member of their body, their origins, and the method or
	// function and the position of the untyped parameter they are, through the variables closures capture by value.

	/**
	 * @param array<Node> $ast
	 * @return array<string, Receiver>
	 */
	public function receivers(array $ast): array
	{
		$this->receivers = [];
		try {
			$this->extract($ast);

			return $this->receivers ?? [];
		} finally {
			$this->receivers = null;
		}
	}

	// The writes of the file to an instance property of the name, on any object: the class and the member of their body,
	// what they write and its origins (for an argument, the callee as the facts name it, and its position), and the
	// method or function and the position of the untyped parameter a written variable is (parameterOf()). A promoted
	// constructor parameter writes its value; a reference taken, a destructuring, a foreach target and a property named
	// by an expression are unknown.

	/**
	 * @param array<Node> $ast
	 * @return list<PropertyWrite>
	 */
	public function propertyWrites(array $ast, string $property): array
	{
		$this->written = $property;
		$this->writes = [];
		try {
			$this->extract($ast);

			return $this->writes;
		} finally {
			$this->written = null;
			$this->writes = [];
		}
	}

	private function propertyWrite(Node $node, AddContext $context, string $property): void
	{
		if ($node instanceof ClassMethod && $node->name->toLowerString() === '__construct') {
			foreach ($node->getParams() as $param) {
				if ($param->flags !== 0 && $param->var instanceof Variable && $param->var->name === $property) {
					$this->writes[] = [
						$context->getClass(),
						$context->getMember(),
						self::WRITE_VALUE,
						$this->origins($param->var, $context, 0),
						-1,
						self::parameterOf($property, $context),
					];
				}
			}

			return;
		}

		if ($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp\Coalesce) {
			$target = $this->writtenProperty($node->var, $property);
			if ($target !== null) {
				$this->writes[] = $node instanceof AssignRef || $target === self::WRITE_UNKNOWN
					? [$context->getClass(), $context->getMember(), self::unknownOf($target), [], -1, null]
					: [
						$context->getClass(),
						$context->getMember(),
						$target,
						$this->origins($node->expr, $context, 0),
						-1,
						$node->expr instanceof Variable && is_string($node->expr->name)
							? self::parameterOf($node->expr->name, $context)
							: null,
					];
			}

			if ($node->var instanceof List_ || $node->var instanceof Array_) {
				$this->unknownItems($node->var, $context, $property);
			}

			$source = $node instanceof AssignRef ? $this->writtenProperty($node->expr, $property) : null;
			if ($source !== null) {
				$this->writes[] = [$context->getClass(), $context->getMember(), self::unknownOf($source), [], -1, null];
			}

			return;
		}

		if ($node instanceof Foreach_) {
			foreach ([$node->keyVar, $node->valueVar] as $target) {
				if ($target instanceof List_ || $target instanceof Array_) {
					$this->unknownItems($target, $context, $property);
				}

				$written = $target === null ? null : $this->writtenProperty($target, $property);
				if ($written !== null) {
					$this->writes[] = [$context->getClass(), $context->getMember(), self::unknownOf(
						$written,
					), [], -1, null];
				}
			}

			$iterated = $node->byRef ? $this->writtenProperty($node->expr, $property) : null;
			if ($iterated !== null) {
				$this->writes[] = [$context->getClass(), $context->getMember(), self::WRITE_UNKNOWN_ELEMENT, [], -1, null];
			}

			return;
		}

		if ($node instanceof Array_) {
			foreach ($node->items as $item) {
				$written = $item->byRef ? $this->writtenProperty($item->value, $property) : null;
				if ($written !== null) {
					$this->writes[] = [$context->getClass(), $context->getMember(), self::unknownOf(
						$written,
					), [], -1, null];
				}
			}

			return;
		}

		if ($node instanceof CallLike && !$node->isFirstClassCallable()) {
			$this->writingCall($node, $context, $property);
		}
	}

	// A call handed the property or an element of it, which a parameter taken by reference may write: array_push() and
	// array_unshift() write the other arguments as elements, any other callee by the reflection of its parameter.
	private function writingCall(CallLike $call, AddContext $context, string $property): void
	{
		$callee = null;
		if ($call instanceof FuncCall) {
			$callee = $call->name instanceof Name ? ['func', self::functionName($call->name)] : null;
		} elseif (
			(
				$call instanceof MethodCall
				|| $call instanceof NullsafeMethodCall
			)
			&& $call->name instanceof Identifier
		) {
			$callee = ['method', $call->name->toString(), ...self::first($this->origins($call->var, $context, 0))];
		} elseif ($call instanceof StaticCall && $call->class instanceof Name && $call->name instanceof Identifier) {
			$callee = ['static', $call->class->toString(), $call->name->toString()];
		} elseif ($call instanceof New_ && $call->class instanceof Name) {
			$callee = ['new', $call->class->toString()];
		}

		$args = self::arguments($call);
		foreach ($args as $position => $arg) {
			$written = $arg === null ? null : $this->writtenProperty($arg->value, $property);
			if ($written === null) {
				continue;
			}

			$function = $callee !== null && $callee[0] === 'func'
				? strtolower(substr($callee[1], (int) strrpos('\\' . $callee[1], '\\')))
				: null;
			if ($function !== null && $written !== self::WRITE_UNKNOWN && in_array($function, self::REORDERING, true)) {
				if ($function === 'array_splice' && count($args) > 3) {
					$this->writes[] = [$context->getClass(), $context->getMember(), self::WRITE_UNKNOWN_ELEMENT, [], -1, null];
				}

				continue;
			}

			if (
				$position === 0
				&& $written !== self::WRITE_UNKNOWN
				&& (
					$function === 'array_push'
					|| $function === 'array_unshift'
				)
			) {
				foreach ($args as $at => $value) {
					if ($at === 0) {
						continue;
					}

					$this->writes[] = $value === null || $value->unpack
						? [$context->getClass(), $context->getMember(), self::WRITE_UNKNOWN_ELEMENT, [], -1, null]
						: [
							$context->getClass(),
							$context->getMember(),
							self::WRITE_ELEMENT,
							$this->origins($value->value, $context, 0),
							-1,
							null,
						];
				}

				continue;
			}

			$this->writes[] = $callee === null || $arg->unpack || $arg->name !== null || $written === self::WRITE_UNKNOWN
				? [$context->getClass(), $context->getMember(), self::unknownOf($written), [], -1, null]
				: [
					$context->getClass(),
					$context->getMember(),
					$written === self::WRITE_VALUE ? self::WRITE_ARGUMENT : self::WRITE_ELEMENT_ARGUMENT,
					[$callee],
					$position,
					null,
				];
		}
	}

	/**
	 * @param List_|Array_ $target
	 */
	private function unknownItems(Expr $target, AddContext $context, string $property): void
	{
		foreach ($target->items as $item) {
			if ($item === null) {
				continue;
			}

			if ($item->value instanceof List_ || $item->value instanceof Array_) {
				$this->unknownItems($item->value, $context, $property);

				continue;
			}

			$written = $this->writtenProperty($item->value, $property);
			if ($written !== null) {
				$this->writes[] = [$context->getClass(), $context->getMember(), self::unknownOf(
					$written,
				), [], -1, null];
			}
		}
	}

	// Whether the expression is the property (its value), an element of it at any depth, or a property named by an
	// expression, which may be it.

	/**
	 * @return self::WRITE_VALUE|self::WRITE_ELEMENT|self::WRITE_UNKNOWN|null
	 */
	private function writtenProperty(Expr $expr, string $property): ?string
	{
		$element = false;
		while ($expr instanceof ArrayDimFetch) {
			$element = true;
			$expr = $expr->var;
		}

		if (!$expr instanceof PropertyFetch) {
			return null;
		}

		if (!$expr->name instanceof Identifier) {
			return self::WRITE_UNKNOWN;
		}

		if ($expr->name->toString() !== $property) {
			return null;
		}

		return $element ? self::WRITE_ELEMENT : self::WRITE_VALUE;
	}

	/**
	 * @return self::WRITE_UNKNOWN|self::WRITE_UNKNOWN_ELEMENT
	 */
	private static function unknownOf(string $written): string
	{
		return $written === self::WRITE_ELEMENT ? self::WRITE_UNKNOWN_ELEMENT : self::WRITE_UNKNOWN;
	}

	/**
	 * @param array<mixed> $nodes
	 */
	private function walk(array $nodes, AddContext $context): void
	{
		foreach ($nodes as $node) {
			if ($node instanceof Node) {
				$this->visit($node, $context);
			}
		}
	}

	private function visit(Node $node, AddContext $context): void
	{
		if ($node instanceof ClassLike) {
			$name = DeclaredNames::ofClass($node);
			if ($name !== null) {
				$this->declare($node, $name);
			}

			$context = new AddContext($name, true, $node instanceof Trait_, '{class}', null, []);
		} elseif ($node instanceof ClassMethod) {
			if (
				$this->replaced !== []
				&& isset($this->replaced[strtolower($context->getClass() . '::' . $node->name->toString())])
			) {
				return;
			}

			$context = $context->entering(
				$node->name->toString(),
				$node,
				$node->stmts ?? [],
				false,
				$this->siting && UntypedScope::isTypedBody($node->stmts ?? []),
			);
		} elseif ($node instanceof Function_) {
			$context = new AddContext(
				null,
				false,
				false,
				DeclaredNames::ofFunction($node),
				$node,
				$node->stmts,
				false,
				$this->siting && UntypedScope::isTypedBody($node->stmts),
			);
		} elseif ($node instanceof Closure || $node instanceof ArrowFunction) {
			$context = $context->enteringClosure(
				$node,
				$node instanceof Closure ? $node->stmts : [$node->expr],
				$node->static,
				UntypedScope::isTypedBody($node instanceof Closure ? $node->stmts : [$node->expr]),
			);
		}

		$this->sites($node, $context);
		$this->reference($node, $context);
		$this->callback($node, $context);
		if ($this->receivers !== null) {
			foreach (self::removalVariables($node) as $variable) {
				$this->receiver($variable, $context);
			}
		}

		if ($this->written !== null) {
			$this->propertyWrite($node, $context, $this->written);
		}

		foreach ($node->getSubNodeNames() as $subName) {
			// @phpstan-ignore property.dynamicName
			$sub = $node->$subName;
			if ($sub instanceof Node) {
				$this->visit($sub, $context);
			} elseif (is_array($sub)) {
				$this->walk($sub, $context);
			}
		}
	}

	/**
	 * @return list<Variable>
	 */
	private static function removalVariables(Node $node): array
	{
		$expressions = [];
		if ($node instanceof Unset_) {
			foreach ($node->vars as $var) {
				if ($var instanceof ArrayDimFetch) {
					$expressions[] = $var->var;
				}
			}
		} elseif (
			($node instanceof MethodCall || $node instanceof NullsafeMethodCall || $node instanceof StaticCall)
			&& (!$node->name instanceof Identifier || in_array(
				$node->name->toLowerString(),
				ComponentRemovals::DETACHING,
				true,
			))
		) {
			if (!$node instanceof StaticCall) {
				$expressions[] = $node->var;
			}

			foreach ($node->getRawArgs() as $arg) {
				if ($arg instanceof Arg) {
					$expressions[] = $arg->value;
				}
			}
		} elseif ($node instanceof Array_) {
			$named = count($node->items) === 2;
			foreach ($node->items as $item) {
				$expressions[] = $item->value;
				$named = $named || $item->value instanceof String_;
			}

			if (!$named) {
				return [];
			}
		} elseif ($node instanceof Assign && $node->var instanceof ArrayDimFetch && $node->expr instanceof String_) {
			$expressions[] = $node->var->var;
		}

		$variables = [];
		foreach ($expressions as $expression) {
			// The collection an element is read from: `$holders[0]->setParent(null)`.
			if ($expression instanceof ArrayDimFetch) {
				$expression = $expression->var;
			}

			if ($expression instanceof Variable && is_string($expression->name) && $expression->name !== 'this') {
				$variables[] = $expression;
			}
		}

		return $variables;
	}

	private function receiver(Variable $variable, AddContext $context): void
	{
		$key = TypedAddSites::key($variable);
		if ($key === null || !is_string($variable->name)) {
			return;
		}

		$this->receivers[$key] = [
			$context->getClass(),
			$context->getMember(),
			$this->origins($variable, $context, 0),
			self::parameterOf($variable->name, $context),
			$this->elementParametersOf($variable->name, $context),
		];
	}

	// A closure or an arrow function given to an array function as its callback: the arrays whose elements each of its
	// parameters takes, by the parameter's position.
	private function callback(Node $node, AddContext $context): void
	{
		if (!$node instanceof FuncCall || !$node->name instanceof Name || $node->isFirstClassCallable()) {
			return;
		}

		$args = array_values($node->getArgs());
		$name = $node->name->toLowerString();
		$name = substr($name, (int) strrpos('\\' . $name, '\\'));
		$at = self::CALLBACKS[$name] ?? null;
		if ($at === null) {
			return;
		}

		[$callbackAt, $arrays] = $at;
		$callback = $args[$callbackAt]->value ?? null;
		if (!$callback instanceof Closure && !$callback instanceof ArrowFunction) {
			return;
		}

		$elements = [];
		foreach ($arrays as $parameter => $arrayAt) {
			if (isset($args[$arrayAt]) && !$args[$arrayAt]->unpack) {
				$elements[$parameter] = $args[$arrayAt]->value;
			}
		}

		$this->callbacks[spl_object_id($callback)] = [$elements, $context];
	}

	// What a callback's parameter takes: an element of the array its array function gives it.

	/**
	 * @return list<list<string>>
	 */
	private function callbackOrigins(string $name, AddContext $context, int $depth): array
	{
		$function = $context->getFunction();
		if (
			(!$function instanceof Closure && !$function instanceof ArrowFunction)
			|| !isset($this->callbacks[spl_object_id($function)])
		) {
			return [];
		}

		[$elements, $outer] = $this->callbacks[spl_object_id($function)];
		$origins = [];
		foreach (array_values($function->getParams()) as $position => $param) {
			if (
				$param->var instanceof Variable
				&& $param->var->name === $name
				&& isset($elements[$position])
			) {
				$origins = self::union(
					$origins,
					self::wrapped('iter', [], $this->origins($elements[$position], $outer, $depth + 1)),
				);
			}
		}

		return $origins;
	}

	// The untyped parameters the variable may be an element of, one level deep: a foreach over the parameter, or an
	// element of it read into the variable (`$first = $holders[0]`).

	/**
	 * @return list<array{string, int}>
	 */
	private function elementParametersOf(string $name, AddContext $context): array
	{
		$parameters = [];
		foreach ($this->memoOf($context)[0][$name] ?? [] as $node) {
			$collection = null;
			if ($node instanceof Foreach_ && $node->valueVar instanceof Variable && $node->valueVar->name === $name) {
				$collection = $node->expr;
			} elseif (
				$node instanceof Assign
				&& $node->var instanceof Variable
				&& $node->var->name === $name
				&& $node->expr instanceof ArrayDimFetch
			) {
				$collection = $node->expr->var;
			}

			$parameter = $collection instanceof Variable && is_string($collection->name)
				? self::parameterOf($collection->name, $context)
				: null;
			if ($parameter !== null && !in_array($parameter, $parameters, true)) {
				$parameters[] = $parameter;
			}
		}

		return $parameters;
	}

	/**
	 * @return array{string, int}|null
	 */
	private static function parameterOf(string $name, AddContext $context): ?array
	{
		$function = $context->getFunction();
		while ($function instanceof Closure || $function instanceof ArrowFunction) {
			foreach ($function->getParams() as $param) {
				if ($param->var instanceof Variable && $param->var->name === $name) {
					return null;
				}
			}

			if ($function instanceof Closure) {
				$captured = false;
				foreach ($function->uses as $use) {
					$captured = $captured || ($use->var->name === $name && !$use->byRef);
				}

				if (!$captured) {
					return null;
				}
			}

			$context = $context->getOuter();
			if ($context === null) {
				return null;
			}

			$function = $context->getFunction();
		}

		if (!$function instanceof ClassMethod && !$function instanceof Function_) {
			return null;
		}

		foreach (array_values($function->getParams()) as $position => $param) {
			if ($param->var instanceof Variable && $param->var->name === $name) {
				return $param->type === null && !$param->variadic && !$param->byRef
					? [
						$function instanceof ClassMethod ? $function->name->toString() : DeclaredNames::ofFunction(
							$function,
						),
						$position,
					]
					: null;
			}
		}

		return null;
	}

	// What may call a method by its name: a call whose arguments the facts hand, on `$this`, `self`, `static` or
	// `parent` by the class making it and on anything else by its name alone, and anything else naming it — a
	// first-class callable, a string, a property a magic accessor reads or writes; a call, a property or a callable
	// array whose method is named by an expression is a marker of the receiver's origins (Instances).
	private function reference(Node $node, AddContext $context): void
	{
		if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
			if (!$node->name instanceof Identifier) {
				$this->marker($context, 'm', $this->origins($node->var, $context, 0));
			} elseif ($node->isFirstClassCallable()) {
				$this->references[0][$node->name->toLowerString()] = true;
			} elseif (
				$node->var instanceof Variable
				&& $node->var->name === 'this'
				&& $context->thisOrigin() === ['this']
			) {
				$this->references[1][strtolower((string) $context->getClass())][$node->name->toLowerString()] = true;
			} else {
				$this->references[3][$node->name->toLowerString()] = true;
			}
		} elseif ($node instanceof StaticCall) {
			if (!$node->name instanceof Identifier) {
				$this->marker(
					$context,
					'm',
					$node->class instanceof Name ? $this->classOrigins($node->class, $context) : [['unknown']],
				);
			} elseif ($node->isFirstClassCallable()) {
				$this->references[0][$node->name->toLowerString()] = true;
			} elseif (
				$node->class instanceof Name
				&& in_array($node->class->toLowerString(), ['self', 'static', 'parent'], true)
				&& $context->getClass() !== null
			) {
				$this->references[1][strtolower($context->getClass())][$node->name->toLowerString()] = true;
			} else {
				$this->references[3][$node->name->toLowerString()] = true;
			}
		} elseif ($node instanceof String_) {
			$value = $node->value;
			$at = strrpos($value, '::');
			if ($at !== false) {
				$value = substr($value, $at + 2);
			}

			// A name that is not valid UTF-8 cannot travel in the collected data; no method is called so in practice.
			if (
				preg_match('~^[a-z_\x80-\xff][a-z0-9_\x80-\xff]*$~i', $value) === 1
				&& preg_match('~~u', $value) === 1
			) {
				$this->references[0][strtolower($value)] = true;
			}
		} elseif (
			$node instanceof PropertyFetch
			|| $node instanceof NullsafePropertyFetch
			|| $node instanceof StaticPropertyFetch
		) {
			if ($node->name instanceof Identifier) {
				$property = $node->name->toLowerString();
				foreach (['get', 'is', 'set'] as $accessor) {
					$this->references[0][$accessor . $property] = true;
				}
			} elseif (!$node instanceof StaticPropertyFetch) {
				$this->marker($context, 'p', $this->origins($node->var, $context, 0));
			}
		} elseif (
			$node instanceof Array_
			&& !isset($this->targets[spl_object_id($node)])
			&& count($node->items) === 2
			&& $node->items[0]->key === null
			&& $node->items[1]->key === null
			&& !$node->items[1]->value instanceof String_
			&& !self::cannotBeString($node->items[1]->value)
		) {
			$receiver = $node->items[0]->value;
			$this->marker(
				$context,
				'm',
				$receiver instanceof String_ || $receiver instanceof ClassConstFetch
					? [['unknown']]
					: $this->origins($receiver, $context, 0),
			);
		}
	}

	/**
	 * @param list<list<string>> $origins
	 */
	private function marker(AddContext $context, string $kind, array $origins): void
	{
		if ($origins === [['none']]) {
			return;
		}

		$this->references[2][] = [self::memberKey($context), $kind, $origins, $context->getClass()];
	}

	/**
	 * @return list<list<string>>
	 */
	private function classOrigins(Name $class, AddContext $context): array
	{
		$name = $class->toLowerString();
		if ($name === 'self' || $name === 'static' || $name === 'parent') {
			return [$context->thisOrigin()];
		}

		return [['type', $class->toString()]];
	}

	// The method a context belongs to, `class::method` in lower case, a closure's that of the body creating it; an empty
	// string for code no method holds (a function, a script, a class's own declarations), which always runs.
	public static function memberKey(AddContext $context): string
	{
		return self::key($context->getClass(), $context->getMember());
	}

	public static function key(?string $class, string $member): string
	{
		$at = strpos($member, ComponentAdd::CLOSURE);
		$base = $at === false ? $member : substr($member, 0, $at);
		if ($class === null || $base === '{class}' || $base === '{main}' || $base === '') {
			return '';
		}

		return strtolower($class) . '::' . strtolower($base);
	}

	private function declare(ClassLike $node, string $name): void
	{
		if ($node instanceof Class_) {
			$kind = DeclaredHierarchy::CLASS_;
			$supertypes = $node->extends !== null ? [$node->extends, ...$node->implements] : $node->implements;
		} elseif ($node instanceof Interface_) {
			$kind = DeclaredHierarchy::INTERFACE_;
			$supertypes = $node->extends;
		} elseif ($node instanceof Trait_) {
			$kind = DeclaredHierarchy::TRAIT_;
			$supertypes = [];
		} else {
			return;
		}

		$traits = [];
		foreach ($node->stmts as $statement) {
			if ($statement instanceof TraitUse) {
				foreach ($statement->traits as $trait) {
					$traits[] = $trait->toString();
				}
			}
		}

		$names = [];
		foreach ($supertypes as $supertype) {
			$names[] = $supertype->toString();
		}

		$methods = [];
		foreach ($node->getMethods() as $method) {
			$methods[] = $method->name->toLowerString();
		}

		$this->declarations[] = [$kind, $name, $names, $traits, $methods];
	}

	private function sites(Node $node, AddContext $context): void
	{
		// An operator other than `??=` writes what it computes from the child read, and an increment or decrement adds
		// nothing (ComponentAddsRuntimeParityTest): no component reaches offsetSet().
		if (
			($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp)
			&& $node->var instanceof ArrayDimFetch
		) {
			if ($node instanceof Assign || $node instanceof AssignOp\Coalesce) {
				$this->elementWrite($node->var, $context, $node->expr);
			} elseif ($node instanceof AssignRef) {
				$this->elementWrite($node->var, $context, null);
			}

			return;
		}

		if (
			(
				$node instanceof Assign
				|| $node instanceof AssignRef
			)
			&& (
				$node->var instanceof List_
				|| $node->var instanceof Array_
			)
		) {
			$this->targets($node->var);
			$this->destructured($node->var, $context);
		}

		if (
			($node instanceof PreInc || $node instanceof PreDec || $node instanceof PostInc || $node instanceof PostDec)
			&& $node->var instanceof ArrayDimFetch
		) {
			return;
		}

		if ($node instanceof Foreach_) {
			foreach ([$node->keyVar, $node->valueVar] as $target) {
				if ($target instanceof ArrayDimFetch) {
					$this->elementWrite($target, $context, null);
				} elseif ($target instanceof List_ || $target instanceof Array_) {
					$this->targets($target);
					$this->destructured($target, $context);
				}
			}

			return;
		}

		if ($node instanceof StaticCall && $node->class instanceof Name && $node->name instanceof Identifier) {
			$method = $node->name->toLowerString();
			if ($method === 'addcomponent' || $method === 'offsetset') {
				$this->componentCall($node, $method, [$context->thisOrigin()], $context, null);
			}
		}

		if ($node instanceof Array_ && !isset($this->targets[spl_object_id($node)]) && self::isCallableArray($node)) {
			$items = $node->items;
			$this->add($context, $this->origins($items[0]->value, $context, 0), null, [], ['r' => $items[0]->value]);

			return;
		}

		if ($node instanceof MethodCall || $node instanceof NullsafeMethodCall) {
			$this->methodCall($node, $context);

			return;
		}

		if ($node instanceof StaticCall) {
			if (!$node->class instanceof Name && $node->name instanceof Identifier) {
				// A static call on a class an expression names: a call of the method on that class, typed by the classes
				// PHPStan gives the expression (ruling 2026-11-26), any class in the syntax.
				$this->handed(
					$context,
					['method', $node->name->toString(), 'class'],
					self::arguments($node),
					$node->class,
					's',
				);

				return;
			}

			$this->handed(
				$context,
				$node->class instanceof Name && $node->name instanceof Identifier
					? ['static', $node->class->toString(), $node->name->toString()]
					: ['dynamic'],
				self::arguments($node),
				null,
			);

			return;
		}

		if ($node instanceof FuncCall) {
			$this->handed(
				$context,
				$node->name instanceof Name ? ['func', self::functionName($node->name)] : ['dynamic'],
				self::arguments($node),
				null,
			);

			return;
		}

		if ($node instanceof New_) {
			$this->handed(
				$context,
				$node->class instanceof Name ? ['new', $node->class->toString()] : ['dynamic'],
				self::arguments($node),
				null,
			);
		}
	}

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private function methodCall(Expr $call, AddContext $context): void
	{
		if (!$call->name instanceof Identifier) {
			$this->add($context, $this->origins($call->var, $context, 0), null, [], ['r' => $call->var]);
			$this->handed($context, ['dynamic'], self::arguments($call), null);

			return;
		}

		$method = strtolower($call->name->toString());
		if ($method === 'addcomponent' || $method === 'offsetset') {
			$this->componentCall($call, $method, $this->origins($call->var, $context, 0), $context, $call->var);

			return;
		}

		$spelled = $call->name->toString();
		if (strncmp($method, 'add', 3) === 0 && $method !== 'add') {
			$this->formsAdd($call, $spelled, $context);
		}

		$this->handed(
			$context,
			['method', $spelled, ...self::first($this->origins($call->var, $context, 0))],
			self::arguments($call),
			$call->var,
		);
	}

	// A call of an `add*()` method, which adds a child under its first argument where the receiver is a form container
	// (`$form->addText('x')`, a catalog factory, a first-party one). A receiver a `new` of the body creates is the
	// builder's own form, whose adds the trace reads; a first-party `add*()` method adding through `$this` under its own
	// parameter is no add of its own: its calls name the child.

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private function formsAdd(Expr $call, string $method, AddContext $context): void
	{
		$receiver = $this->origins($call->var, $context, 0);
		$created = true;
		foreach ($receiver as $origin) {
			$created = $created && $origin[0] === 'new';
		}

		$name = self::argument(self::arguments($call), 0, 'name');
		$function = $context->getFunction();
		if (
			$created
			|| (
				$receiver === [['this']]
				&& $name instanceof Variable
				&& $function instanceof ClassMethod
				&& strncmp($function->name->toLowerString(), 'add', 3) === 0
				&& self::isParameter($function, $name)
			)
		) {
			return;
		}

		$this->add(
			$context,
			$receiver,
			$name === null ? null : self::nameOf($name),
			[],
			['r' => $call->var],
			[ComponentAdd::FORMS_ADD, $method],
		);
	}

	private static function isParameter(FunctionLike $function, Variable $variable): bool
	{
		foreach ($function->getParams() as $param) {
			if ($param->var instanceof Variable && $param->var->name === $variable->name) {
				return true;
			}
		}

		return false;
	}

	// The arguments a call is given, a placeholder of a partial application as null.

	/**
	 * @return array<int, Arg|null>
	 */
	private static function arguments(CallLike $call): array
	{
		$arguments = [];
		foreach ($call->getRawArgs() as $index => $arg) {
			$arguments[$index] = $arg instanceof Arg ? $arg : null;
		}

		return $arguments;
	}

	/**
	 * @param array<int, Arg|null> $args
	 */
	private static function argument(array $args, int $position, string ...$names): ?Expr
	{
		foreach ($args as $index => $arg) {
			if ($arg === null || $arg->unpack) {
				return null;
			}

			if ($arg->name !== null ? in_array($arg->name->toString(), $names, true) : $index === $position) {
				return $arg->value;
			}
		}

		return null;
	}

	/**
	 * @param list<list<string>> $receiver
	 */
	private function componentCall(
		CallLike $call,
		string $method,
		array $receiver,
		AddContext $context,
		?Expr $receiverExpr
	): void
	{
		$args = self::arguments($call);
		$name = $method === 'addcomponent'
			? self::argument($args, 1, 'name')
			: self::argument($args, 0, 'offset', 'name');
		$value = $method === 'addcomponent'
			? self::argument($args, 0, 'component')
			: self::argument($args, 1, 'component', 'value');

		$this->add(
			$context,
			$receiver,
			$name === null ? null : self::nameOf($name),
			$value === null ? [] : $this->valueClasses($value, $context, 0),
			['r' => $receiverExpr, 'v' => $value],
		);
	}

	private function elementWrite(ArrayDimFetch $target, AddContext $context, ?Expr $value): void
	{
		$this->add(
			$context,
			$this->origins($target->var, $context, 0),
			$target->dim === null ? null : self::nameOf($target->dim),
			$value === null ? [] : $this->valueClasses($value, $context, 0),
			['r' => $target->var, 'v' => $value],
		);
	}

	// The arrays a destructuring assigns into, which are no values.

	/**
	 * @param List_|Array_ $target
	 */
	private function targets(Expr $target): void
	{
		$this->targets[spl_object_id($target)] = true;
		foreach ($target->items as $item) {
			if ($item !== null && ($item->value instanceof List_ || $item->value instanceof Array_)) {
				$this->targets($item->value);
			}
		}
	}

	// What a written value may be where it may be a component: the classes a `new` creates (judged by ComponentAdds), or
	// [] for anything else; null where it cannot be one, which no component model accepts (addComponent() takes an
	// IComponent, ComponentAddsRuntimeParityTest). Variables are followed through their assignments as origins() does.

	/**
	 * @return list<string>|null
	 */
	private function valueClasses(Expr $expr, AddContext $context, int $depth): ?array
	{
		$classes = $this->newClasses($expr, $context, $depth);

		return $classes === null ? [] : ($classes === [] ? null : $classes);
	}

	/**
	 * @return list<string>|null
	 */
	private function newClasses(Expr $expr, AddContext $context, int $depth): ?array
	{
		if ($depth > self::MAX_DEPTH) {
			return null;
		}

		if ($expr instanceof New_) {
			return $expr->class instanceof Name ? [$expr->class->toString()] : null;
		}

		if ($expr instanceof Clone_) {
			return $this->newClasses($expr->expr, $context, $depth);
		}

		if ($expr instanceof Assign) {
			return $this->newClasses($expr->expr, $context, $depth);
		}

		if ($expr instanceof Ternary) {
			return self::joined(
				$this->newClasses($expr->if ?? $expr->cond, $context, $depth),
				$this->newClasses($expr->else, $context, $depth),
			);
		}

		if ($expr instanceof Coalesce) {
			return self::joined(
				$this->newClasses($expr->left, $context, $depth),
				$this->newClasses($expr->right, $context, $depth),
			);
		}

		if ($expr instanceof Match_) {
			$classes = [];
			foreach ($expr->arms as $arm) {
				$classes = self::joined($classes, $this->newClasses($arm->body, $context, $depth));
			}

			return $classes;
		}

		if ($expr instanceof Variable) {
			return is_string($expr->name) && $expr->name !== 'this'
				? $this->variableClasses($expr->name, $context, $depth)
				: null;
		}

		if ($expr instanceof Expr\ConstFetch) {
			return in_array($expr->name->toLowerString(), ['null', 'true', 'false'], true) ? [] : null;
		}

		if ($expr instanceof ClassConstFetch) {
			return $expr->name instanceof Identifier && $expr->name->toLowerString() === 'class' ? [] : null;
		}

		return self::cannotBeObject($expr) ? [] : null;
	}

	// A value no object can be: a literal (an interpolated string included), an array, a closure, and what an operator
	// other than `??` and `|>` computes (PHP's own number objects being no components).
	private static function cannotBeObject(Expr $expr): bool
	{
		return $expr instanceof Scalar
			|| $expr instanceof Array_
			|| $expr instanceof Closure
			|| $expr instanceof ArrowFunction
			|| ($expr instanceof Expr\BinaryOp && !$expr instanceof Coalesce && !$expr instanceof Expr\BinaryOp\Pipe)
			|| ($expr instanceof AssignOp && !$expr instanceof AssignOp\Coalesce)
			|| $expr instanceof Expr\BooleanNot
			|| $expr instanceof Expr\Isset_
			|| $expr instanceof Expr\Empty_
			|| $expr instanceof Expr\Instanceof_
			|| $expr instanceof Expr\UnaryMinus
			|| $expr instanceof Expr\UnaryPlus
			|| $expr instanceof Expr\BitwiseNot
			|| $expr instanceof Expr\Print_
			|| $expr instanceof Expr\Throw_
			|| $expr instanceof Expr\Exit_
			|| ($expr instanceof Expr\Cast && !$expr instanceof Expr\Cast\Object_);
	}

	private static function cannotBeString(Expr $expr): bool
	{
		if (
			$expr instanceof String_
			|| $expr instanceof Scalar\InterpolatedString
			|| $expr instanceof Scalar\MagicConst
			|| $expr instanceof Expr\BinaryOp\Concat
			|| $expr instanceof AssignOp\Concat
			|| $expr instanceof Expr\Cast\String_
		) {
			return false;
		}

		return self::cannotBeObject($expr)
			|| (
				$expr instanceof Expr\ConstFetch
				&& in_array($expr->name->toLowerString(), ['null', 'true', 'false'], true)
			);
	}

	// A variable of a function-like: what its parameter declares (a scalar type or a variadic one is none), and what
	// each of its assignments gives where every one is a plain assignment; a variable nothing assigns is undefined. A
	// variable of a script may come from the code including it.

	/**
	 * @return list<string>|null
	 */
	private function variableClasses(string $name, AddContext $context, int $depth): ?array
	{
		$function = $context->getFunction();
		$memo = $this->memoOf($context);
		if ($function === null || $function instanceof ArrowFunction || $memo[1] === true || isset($memo[1][$name])) {
			return null;
		}

		if ($function instanceof Closure) {
			foreach ($function->uses as $use) {
				if ($use->var->name === $name) {
					return null;
				}
			}
		}

		$classes = [];
		foreach ($function->getParams() as $param) {
			if (!$param->var instanceof Variable || $param->var->name !== $name) {
				continue;
			}

			if ($param->byRef || (!$param->variadic && $context->typeOrigins($param->type) !== [['none']])) {
				return null;
			}
		}

		foreach ($memo[0][$name] ?? [] as $node) {
			if (
				!($node instanceof Assign || $node instanceof AssignOp\Coalesce)
				|| !$node->var instanceof Variable
				|| $node->var->name !== $name
			) {
				return null;
			}

			$classes = self::joined($classes, $this->newClasses($node->expr, $context, $depth + 1));
			if ($classes === null) {
				return null;
			}
		}

		return $classes;
	}

	/**
	 * @param list<string>|null $left
	 * @param list<string>|null $right
	 * @return list<string>|null
	 */
	private static function joined(?array $left, ?array $right): ?array
	{
		if ($left === null || $right === null) {
			return null;
		}

		foreach ($right as $class) {
			if (!in_array($class, $left, true)) {
				$left[] = $class;
			}
		}

		return $left;
	}

	/**
	 * @param List_|Array_ $target
	 */
	private function destructured(Expr $target, AddContext $context): void
	{
		foreach ($target->items as $item) {
			if ($item === null) {
				continue;
			}

			if ($item->value instanceof ArrayDimFetch) {
				$this->elementWrite($item->value, $context, null);
			} elseif ($item->value instanceof List_ || $item->value instanceof Array_) {
				$this->destructured($item->value, $context);
			}
		}
	}

	/**
	 * @param list<list<string>> $receiver
	 * @param list<string>|null $name
	 * @param list<string>|null $value
	 * @param array<string, Expr|null> $site
	 * @param list<string> $callee
	 */
	private function add(
		AddContext $context,
		array $receiver,
		?array $name,
		?array $value = [],
		array $site = [],
		array $callee = []
	): void
	{
		if ($receiver === [['none']] || $value === null) {
			return;
		}

		$this->fact([
			ComponentAdd::ADD,
			$context->getClass(),
			$context->getMember(),
			$receiver,
			$name ?? [],
			$callee,
			-1,
			[],
			null,
			$value,
		], $context, $site);
	}

	// A fact equal to one the file already has answers as that one does; its sites are each place it was read at.

	/**
	 * @param AddData $fact
	 * @param array<string, Expr|null> $site
	 */
	private function fact(array $fact, AddContext $context, array $site): void
	{
		$origins = array_values(
			array_filter($fact[3], static fn (array $origin): bool => $origin[0] !== self::ARGUMENTS),
		);
		$fact[3] = $origins === [] ? [['none']] : $origins;
		$key = serialize($fact);
		if (!isset($this->seen[$key])) {
			$this->seen[$key] = count($this->adds);
			$this->adds[] = $fact;
			if ($this->siting) {
				$this->sites[] = [];
			}
		}

		if (!$this->siting) {
			return;
		}

		$keys = [];
		$at = $this->seen[$key];
		foreach ($context->isTyped() ? $site : [] as $kind => $expr) {
			$position = $expr === null ? null : TypedAddSites::key($expr);
			if ($position === null) {
				continue;
			}

			$keys[] = $kind . $position;
			if ($kind === 'c' && TypedAddSites::receiverOf($expr) !== null) {
				$this->widening[$at] = true;
			}
		}

		if (!in_array($keys, $this->sites[$at], true)) {
			$this->sites[$at][] = $keys;
		}
	}

	/**
	 * @param list<string> $callee
	 * @param array<int, Arg|null> $args
	 */
	private function handed(
		AddContext $context,
		array $callee,
		array $args,
		?Expr $receiver,
		string $receiverKind = 'c'
	): void
	{
		$names = [];
		if (self::mayConstructForm($callee)) {
			foreach ($args as $index => $arg) {
				if ($arg === null) {
					continue;
				}

				$names[$arg->name !== null ? $arg->name->toString() : $index] = $arg->unpack ? [] : (self::nameOf(
					$arg->value,
				) ?? []);
			}
		}

		foreach ($args as $index => $arg) {
			if ($arg === null) {
				continue;
			}

			$origins = $arg->unpack
				? $this->unpackedOrigins($arg->value, $context)
				: ($arg->value instanceof Array_
					? $this->itemOrigins($arg->value, $context)
					: $this->origins($arg->value, $context, 0));
			if ($origins === [['none']]) {
				continue;
			}

			$this->fact([
				ComponentAdd::HAND,
				$context->getClass(),
				$context->getMember(),
				$origins,
				[],
				$callee,
				$arg->unpack ? ComponentAdd::UNPACKED : ($arg->name !== null ? ComponentAdd::NAMED : $index),
				$names,
				$arg->name !== null ? $arg->name->toString() : null,
				[],
			], $context, ['a' => $arg->unpack ? null : $arg->value, $receiverKind => $receiver]);
		}
	}

	// An array written as an argument holds no object itself; what its items may be is kept (`arr`) for the calls given
	// a collection of components (ComponentAdds::fedGiven()), no value of the fact otherwise.

	/**
	 * @return list<list<string>>
	 */
	private function itemOrigins(Array_ $array, AddContext $context): array
	{
		$origins = [];
		foreach ($array->items as $item) {
			$itemOrigins = $item->unpack
				? [['unknown']]
				: $this->origins($item->value, $context, 0);
			foreach ($itemOrigins as $origin) {
				if ($origin === ['none'] || $origin[0] === self::ARGUMENTS) {
					continue;
				}

				$origin = count($origin) >= self::MAX_ORIGIN ? ['arr', 'unknown'] : ['arr', ...$origin];
				if (!in_array($origin, $origins, true)) {
					$origins[] = $origin;
				}
			}
		}

		return $origins === [] ? [['none']] : $origins;
	}

	// The values an unpacked argument spreads: those of func_get_args() where it is all the array may be, else unknown.

	/**
	 * @return list<list<string>>
	 */
	private function unpackedOrigins(Expr $value, AddContext $context): array
	{
		$origins = $this->origins($value, $context, 0);
		foreach ($origins as $origin) {
			if ($origin[0] !== self::ARGUMENTS) {
				return [['unknown']];
			}
		}

		return self::wrapped('iter', [], $origins);
	}

	// The names a call's arguments spell matter only to a constructor, which may be nette/application's form's.

	/**
	 * @param list<string> $callee
	 */
	private static function mayConstructForm(array $callee): bool
	{
		return $callee[0] === 'new' || ($callee[0] === 'static' && strtolower($callee[2]) === '__construct');
	}

	/**
	 * @return list<string>|null
	 */
	private static function nameOf(Expr $expr): ?array
	{
		if ($expr instanceof String_) {
			return ['lit', $expr->value];
		}

		if ($expr instanceof Scalar\Int_) {
			return ['lit', (string) $expr->value];
		}

		if ($expr instanceof ClassConstFetch && $expr->class instanceof Name && $expr->name instanceof Identifier) {
			return ['const', $expr->class->toString(), $expr->name->toString()];
		}

		return null;
	}

	private static function isCallableArray(Array_ $array): bool
	{
		if (count($array->items) !== 2) {
			return false;
		}

		[$receiver, $method] = [$array->items[0], $array->items[1]];
		if (
			$receiver->key !== null
			|| $method->key !== null
			|| $receiver->value instanceof String_
			|| $receiver->value instanceof ClassConstFetch
		) {
			return false;
		}

		// A list whose second value is no string is no callable (`[$column++, 1]`, `[$row, ['a' => 1]]`, `[$a, null]`).
		if (self::cannotBeString($method->value)) {
			return false;
		}

		return !$method->value instanceof String_
			|| in_array(strtolower($method->value->value), ['addcomponent', 'offsetset'], true);
	}

	private static function functionName(Name $name): string
	{
		$namespaced = $name->getAttribute('namespacedName');

		return $namespaced instanceof Name ? $namespaced->toString() : $name->toString();
	}

	/**
	 * @param list<list<string>> $origins
	 * @return list<string>
	 */
	private static function first(array $origins): array
	{
		return count($origins) === 1 ? $origins[0] : ['unknown'];
	}

	/**
	 * @return list<list<string>>
	 */
	private function origins(Expr $expr, AddContext $context, int $depth): array
	{
		if ($depth > self::MAX_DEPTH) {
			return [['unknown']];
		}

		if ($expr instanceof Variable) {
			if (!is_string($expr->name)) {
				return [['unknown']];
			}

			if ($expr->name === 'this') {
				return [$context->thisOrigin()];
			}

			return $this->variableOrigins($expr->name, $context, $depth);
		}

		if ($expr instanceof New_) {
			return $expr->class instanceof Name ? [['new', $expr->class->toString()]] : [['unknown']];
		}

		if ($expr instanceof Clone_) {
			return $this->origins($expr->expr, $context, $depth);
		}

		if ($expr instanceof Assign || $expr instanceof AssignRef) {
			return $this->origins($expr->expr, $context, $depth);
		}

		if ($expr instanceof ArrayDimFetch) {
			$path = self::childPath($expr);
			if ($path !== null && $context->thisOrigin() === ['this']) {
				return [['child', $path]];
			}

			return self::wrapped('dim', [], $this->origins($expr->var, $context, $depth));
		}

		if (
			(
				$expr instanceof PropertyFetch
				|| $expr instanceof NullsafePropertyFetch
			)
			&& $expr->name instanceof Identifier
		) {
			if ($expr->var instanceof Variable && $expr->var->name === 'this' && $context->thisOrigin() === ['this']) {
				return [['property', $expr->name->toString()]];
			}

			return self::wrapped('prop', [$expr->name->toString()], $this->origins($expr->var, $context, $depth));
		}

		if (($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) && $expr->name instanceof Identifier) {
			$path = self::childPath($expr);
			if ($path !== null && $context->thisOrigin() === ['this']) {
				return [['child', $path]];
			}

			return self::wrapped(
				'call',
				[$expr->name->toString() . self::lookedUpClass($expr)],
				$this->origins($expr->var, $context, $depth),
			);
		}

		if ($expr instanceof StaticCall && $expr->class instanceof Name && $expr->name instanceof Identifier) {
			return [['static', $expr->class->toString(), $expr->name->toString()]];
		}

		if (
			$expr instanceof StaticPropertyFetch
			&& $expr->class instanceof Name
			&& $expr->name instanceof VarLikeIdentifier
		) {
			return [['sprop', $expr->class->toString(), $expr->name->toString()]];
		}

		if ($expr instanceof FuncCall && $expr->name instanceof Name) {
			$name = strtolower(self::functionName($expr->name));
			if ($name === 'func_get_args' || $name === 'func_get_arg') {
				$arguments = $this->argumentOrigins($context, $depth);
				if ($arguments !== null) {
					return $name === 'func_get_arg' ? $arguments : self::wrapped(self::ARGUMENTS, [], $arguments);
				}
			}

			return [['func', self::functionName($expr->name)]];
		}

		if ($expr instanceof Ternary) {
			return self::union(
				$this->origins($expr->if ?? $expr->cond, $context, $depth),
				$this->origins($expr->else, $context, $depth),
			);
		}

		if ($expr instanceof Coalesce) {
			return self::union(
				$this->origins($expr->left, $context, $depth),
				$this->origins($expr->right, $context, $depth),
			);
		}

		if ($expr instanceof Match_) {
			$origins = [];
			foreach ($expr->arms as $arm) {
				$origins = self::union($origins, $this->origins($arm->body, $context, $depth));
			}

			return $origins === [] ? [['none']] : $origins;
		}

		if (
			$expr instanceof Scalar
			|| $expr instanceof Array_
			|| ($expr instanceof Expr\BinaryOp && !$expr instanceof Expr\BinaryOp\Pipe)
			|| $expr instanceof Expr\BooleanNot
			|| $expr instanceof Expr\Isset_
			|| $expr instanceof Expr\Empty_
			|| $expr instanceof Expr\Instanceof_
			|| $expr instanceof Expr\ConstFetch
			|| $expr instanceof ClassConstFetch
			|| $expr instanceof Closure
			|| $expr instanceof ArrowFunction
			|| $expr instanceof PreInc
			|| $expr instanceof PreDec
			|| $expr instanceof PostInc
			|| $expr instanceof PostDec
			|| $expr instanceof Expr\UnaryMinus
			|| $expr instanceof Expr\UnaryPlus
			|| $expr instanceof Expr\BitwiseNot
			|| ($expr instanceof Expr\Cast && !$expr instanceof Expr\Cast\Object_)
		) {
			return [['none']];
		}

		return [['unknown']];
	}

	/**
	 * @return list<list<string>>
	 */
	private function variableOrigins(string $name, AddContext $context, int $depth): array
	{
		// A variable followed again while its own origins are followed depends on itself (`$values = $values['filter']`,
		// a loop of such assignments): the cycle is its fixpoint, resolved where the variable is (selfDependent()).
		$following = spl_object_id($context) . ' ' . $name;
		if (isset($this->following[$following])) {
			return [[self::SELF, $name]];
		}

		$key = spl_object_id($context) . ' ' . $depth . ' ' . $name . ($this->evidencing ? ' e' : '');
		if (isset($this->variables[$key])) {
			return $this->variables[$key];
		}

		$this->following[$following] = true;
		try {
			$origins = self::selfDependent(
				$name,
				$this->computeVariableOrigins($name, $context, $depth, $this->memoOf($context)),
			);
		} finally {
			unset($this->following[$following]);
		}

		foreach ($origins as $origin) {
			if (in_array(self::SELF, $origin, true)) {
				return $origins;
			}
		}

		return $this->variables[$key] = $origins;
	}

	// The origins of a variable whose assignments read the variable itself: an origin reaching the variable again
	// through element reads and iterations only (`dim`, `iter`) is any number of them applied to its other origins
	// (`dims`, ruling 2026-11-26); through anything else (a call, a property), or with no other origin, it is unknown.

	/**
	 * @param list<list<string>> $origins
	 * @return list<list<string>>
	 */
	private static function selfDependent(string $name, array $origins): array
	{
		$bases = [];
		$cycles = [];
		foreach ($origins as $origin) {
			$at = 0;
			while (in_array($origin[$at] ?? null, ['dim', 'iter'], true)) {
				$at++;
			}

			$tail = array_slice($origin, -2);
			if ($tail === [self::SELF, $name]) {
				$cycles[] = $at === count($origin) - 2;
			} else {
				$bases[] = $origin;
			}
		}

		if ($cycles === []) {
			return $origins;
		}

		if ($bases === [] || in_array(false, $cycles, true)) {
			return self::union($bases, [['unknown']]);
		}

		$left = $bases;
		foreach ($bases as $origin) {
			$left = self::union($left, [['dims', ...$origin]]);
		}

		return $left;
	}

	/**
	 * @param array{array<string, list<Node>>, array<string, true>|true} $memo
	 * @return list<list<string>>
	 */
	private function computeVariableOrigins(string $name, AddContext $context, int $depth, array $memo): array
	{
		$function = $context->getFunction();
		$origins = [];
		if ($function !== null) {
			// A parameter of a constructor is what its callers pass, which ComponentAdds resolves in a project.
			$constructor = $function instanceof ClassMethod
				&& $function->name->toLowerString() === '__construct'
				&& $context->thisOrigin() === ['this'];
			foreach ($function->getParams() as $position => $param) {
				if ($param->var instanceof Variable && $param->var->name === $name) {
					$typeOrigins = $context->typeOrigins($param->type);
					if (
						$function instanceof ClassMethod
						&& !$constructor
						&& !$param->variadic
						&& !$param->byRef
						&& $context->thisOrigin() === ['this']
					) {
						// A parameter of a method is what its calls hand it at its position (ComponentAdds::instancesOf()).
						foreach ($typeOrigins as $index => $typeOrigin) {
							if ($typeOrigin[0] === 'type') {
								$typeOrigins[$index] = [...$typeOrigin, '#' . $position];
							}
						}
					}

					if (
						$typeOrigins === [['none']]
						&& ($function instanceof ClassMethod || $function instanceof Function_)
						&& self::documentsObjects($function, $name)
					) {
						// An array whose PHPDoc may name objects (`array<IComponent>`): its declared type, which the
						// reflection reads.
						$typeOrigins = [[
							'declared',
							$function instanceof ClassMethod ? $function->name->toString() : DeclaredNames::ofFunction(
								$function,
							),
							(string) $position,
						]];
					}

					if (self::declaresData($function, $param, $name)) {
						// Declared `mixed` explicitly: data, never a container (ruling of 2026-11-25).
						$typeOrigins = [['none']];
					} elseif ($constructor && !$param->variadic && !$param->byRef) {
						$typeOrigins = self::wrapped('param', [(string) $position], $typeOrigins);
					} elseif (
						!$param->variadic
						&& !$param->byRef
						&& $param->type === null
					) {
						// What the callers pass, a possible container where the body shows component evidence
						// (ComponentAdds::untypedEvidence(), ruling of 2026-11-25), else what the calls proved to give
						// the method's or the function's parameter a component give it (ComponentAdds::fedOf()).
						$typeOrigins = [$this->evidencing ? ['untyped'] : self::untypedOrigin(
							$this->evidenceOf($context),
							$function,
							$position,
						)];
					}

					$origins = self::union($origins, $typeOrigins);
				}
			}

			// A callback's parameter is also an element of the array its array function gives it.
			$origins = self::union($origins, $this->callbackOrigins($name, $context, $depth));

			// A variable captured by value is what the creating body's variable may be (ruling 2026-11-26); by reference,
			// anything may write it later.
			$outer = $context->getOuter();
			if ($function instanceof Closure) {
				foreach ($function->uses as $use) {
					if ($use->var->name === $name) {
						$origins = self::union(
							$origins,
							$use->byRef || $outer === null
								? [['unknown']]
								: $this->variableOrigins($name, $outer, $depth + 1),
						);
					}
				}
			}

			if ($function instanceof ArrowFunction) {
				$origins = self::union(
					$origins,
					$outer === null ? [['unknown']] : $this->variableOrigins($name, $outer, $depth + 1),
				);
			}
		}

		$assigned = false;
		foreach ($memo[0][$name] ?? [] as $node) {
			if ($node instanceof Assign && $node->var instanceof Variable && $node->var->name === $name) {
				$assigned = true;
				$origins = self::union($origins, $this->origins($node->expr, $context, $depth + 1));
			} elseif (
				($node instanceof AssignRef && $node->var instanceof Variable && $node->var->name === $name)
				|| (($node instanceof Static_ || $node instanceof Global_) && self::declares($node, $name))
				|| (
					($node instanceof Assign || $node instanceof AssignRef)
					&& ($node->var instanceof List_ || $node->var instanceof Array_)
					&& self::destructures($node->var, $name)
				)
				|| (
					$node instanceof Foreach_
					&& ($node->valueVar instanceof List_ || $node->valueVar instanceof Array_)
					&& self::destructures($node->valueVar, $name)
				)
			) {
				$assigned = true;
				$origins = self::union($origins, [['unknown']]);
			} elseif (
				$node instanceof AssignOp\Coalesce
				&& $node->var instanceof Variable
				&& $node->var->name === $name
			) {
				$assigned = true;
				$origins = self::union($origins, $this->origins($node->expr, $context, $depth + 1));
			} elseif (
				$node instanceof Foreach_
				&& $node->valueVar instanceof Variable
				&& $node->valueVar->name === $name
			) {
				$assigned = true;
				$origins = self::union(
					$origins,
					self::wrapped('iter', [], $this->origins($node->expr, $context, $depth + 1)),
				);
			} elseif ($node instanceof Catch_ && $node->var !== null && $node->var->name === $name) {
				$assigned = true;
				foreach ($node->types as $type) {
					$origins = self::union($origins, [['type', $type->toString()]]);
				}
			}
		}

		if ($origins === [] && !$assigned) {
			return $memo[1] === true || isset($memo[1][$name]) ? [['unknown']] : [['none']];
		}

		return $origins === [] ? [['none']] : $origins;
	}

	// What a body shows of components, for its untyped parameters: the classes it creates, the calls and element reads
	// it makes (their origins, which ComponentAdds types), the native class types of its parameters and return, `d`
	// where a doc comment may declare more (`p` for its parameters only, where no return gives anything but `$this`, a
	// scalar or null); `*` where a declared type cannot be read (a dynamic class created, a
	// receiver the syntax lost, `object`, a closure's doc comment, more than MAX_EVIDENCE of them). A dynamic call is no
	// evidence.
	// The values func_get_args() holds in a function-like: its parameters' current values and, beyond them, what its
	// callers pass, which counts as an untyped parameter does (ruling of 2026-11-25). Null where a variadic or a
	// by-reference parameter makes them unknown.

	/**
	 * @return list<list<string>>|null
	 */
	private function argumentOrigins(AddContext $context, int $depth): ?array
	{
		$function = $context->getFunction();
		if ($function === null) {
			return null;
		}

		$origins = [$this->evidencing ? ['untyped'] : ['untyped', $this->evidenceOf($context)]];
		foreach ($function->getParams() as $param) {
			if (
				$param->variadic
				|| $param->byRef
				|| !$param->var instanceof Variable
				|| !is_string($param->var->name)
			) {
				return null;
			}

			$origins = self::union($origins, $this->variableOrigins($param->var->name, $context, $depth + 1));
		}

		return $origins;
	}

	/**
	 * @param int|string $position
	 * @return list<string>
	 */
	private static function untypedOrigin(string $evidence, FunctionLike $function, $position): array
	{
		if ($function instanceof ClassMethod) {
			return ['untyped', $evidence, $function->name->toString(), (string) $position];
		}

		if ($function instanceof Function_) {
			return ['untyped', $evidence, DeclaredNames::ofFunction($function), (string) $position];
		}

		return ['untyped', $evidence];
	}

	private function evidenceOf(AddContext $context): string
	{
		$id = spl_object_id($context);
		$known = $this->evidence[$id] ?? null;
		if ($known !== null && $known[0] === $context) {
			return $known[1];
		}

		$this->evidencing = true;
		// The evidence reads the body afresh: the variables followed for the fact are no cycle of it.
		$following = $this->following;
		$this->following = [];
		try {
			$atoms = [];
			$function = $context->getFunction();
			if ($function !== null) {
				$this->signatureEvidence($function, $atoms);
			}

			$this->bodyEvidence($context->getStatements(), $context, $atoms);
			$evidence = count($atoms) > self::MAX_EVIDENCE ? '*' : implode("\x1e", array_keys($atoms));
		} catch (CannotTell $e) {
			$evidence = '*';
		} finally {
			$this->evidencing = false;
			$this->following = $following;
		}

		$this->evidence[$id] = [$context, $evidence];

		return $evidence;
	}

	/**
	 * @param array<string, true> $atoms
	 */
	private function signatureEvidence(FunctionLike $function, array &$atoms): void
	{
		// A declared return counts unless every return gives `$this`, a scalar or null (ruling 2026-11-26).
		$returnCounts = FunctionReturns::returnsNothingElse($function) !== true;
		if (self::documents($function, $returnCounts)) {
			$atoms[$returnCounts ? 'd' : 'p'] = true;
		}

		$types = $returnCounts ? [$function->getReturnType()] : [];
		foreach ($function->getParams() as $param) {
			$types[] = $param->type;
		}

		foreach ($types as $type) {
			foreach ($type === null ? [] : [$type] as $declared) {
				$inner = $declared instanceof NullableType
					? [$declared->type]
					: (
					$declared instanceof UnionType || $declared instanceof IntersectionType ? $declared->types : [$declared]
				);
				foreach ($inner as $member) {
					if ($member instanceof Name) {
						$atoms['t' . $member->toString()] = true;
					} elseif ($member instanceof Identifier && $member->toLowerString() === 'object') {
						$atoms['*'] = true;
					}
				}
			}
		}

		if (isset($atoms['*'])) {
			throw new CannotTell();
		}
	}

	private static function documents(FunctionLike $function, bool $return = true): bool
	{
		$doc = $function->getDocComment();

		return $doc !== null
			&& preg_match(
				'~@(?:phpstan-|psalm-)?(?:param' . ($return ? '|return' : '') . ')\b~',
				$doc->getText(),
			) === 1;
	}

	/**
	 * @param array<mixed> $nodes
	 * @param array<string, true> $atoms
	 */
	private function bodyEvidence(array $nodes, AddContext $context, array &$atoms): void
	{
		foreach ($nodes as $node) {
			if (!$node instanceof Node || $node instanceof ClassLike) {
				continue;
			}

			if ($node instanceof Closure || $node instanceof ArrowFunction) {
				$statements = $node instanceof Closure ? $node->stmts : [$node->expr];
				if (self::documents($node)) {
					throw new CannotTell();
				}

				$this->signatureEvidence($node, $atoms);

				$this->bodyEvidence($statements, $context->enteringClosure($node, $statements, $node->static), $atoms);

				continue;
			}

			if ($node instanceof New_) {
				if (!$node->class instanceof Name) {
					throw new CannotTell();
				}

				$atoms['n' . $node->class->toString()] = true;
			} elseif (
				// A dynamic call declares no type the rule could read: no evidence (ruling 2026-11-26).
				!self::isDynamicCall($node)
				&& ($node instanceof MethodCall
				|| $node instanceof NullsafeMethodCall
				|| $node instanceof StaticCall
				|| $node instanceof FuncCall
				|| $node instanceof ArrayDimFetch)
			) {
				foreach ($this->origins($node, $context, 0) as $origin) {
					$root = ComponentAdd::root($origin);
					if ($root === 'unknown' && $node instanceof ArrayDimFetch) {
						continue;
					}

					if ($root === 'unknown') {
						throw new CannotTell();
					}

					if ($root !== 'none' && $root !== 'untyped') {
						$atoms['c' . implode("\x1f", $origin)] = true;
					}
				}
			}

			if (count($atoms) > self::MAX_EVIDENCE) {
				throw new CannotTell();
			}

			foreach ($node->getSubNodeNames() as $subName) {
				// @phpstan-ignore property.dynamicName
				$sub = $node->$subName;
				$this->bodyEvidence(is_array($sub) ? $sub : [$sub], $context, $atoms);
			}
		}
	}

	private static function isDynamicCall(Node $node): bool
	{
		return (($node instanceof MethodCall || $node instanceof NullsafeMethodCall) && !$node->name instanceof Identifier)
			|| ($node instanceof StaticCall && (!$node->class instanceof Name || !$node->name instanceof Identifier))
			|| ($node instanceof FuncCall && !$node->name instanceof Name);
	}

	// Whether a PHPDoc tag of the parameter names anything but the types no object can be (scalars, arrays of them):
	// `array<IComponent>`, `list<Control>`, a shape, an alias.
	private static function documentsObjects(FunctionLike $function, string $name): bool
	{
		$doc = $function->getDocComment();
		if ($doc === null || preg_match_all(
			'~@(?:phpstan-|psalm-)?param\s+(.+?)\s+(?:&\s*)?(?:\.\.\.\s*)?\$' . preg_quote(
				$name,
				'~',
			) . '(?![\w\x80-\xff])~',
			$doc->getText(),
			$matches,
		) === 0) {
			return false;
		}

		foreach ($matches[1] as $type) {
			preg_match_all('~[a-z_\\\\\x80-\xff][\w\\\\\x80-\xff-]*~i', $type, $names);
			foreach ($names[0] as $typeName) {
				if (!in_array(strtolower($typeName), self::SCALAR_DOC_TYPES, true)) {
					return true;
				}
			}
		}

		return false;
	}

	// A parameter declared `mixed`, natively or by every PHPDoc tag naming it.
	private static function declaresData(FunctionLike $function, Param $param, string $name): bool
	{
		if ($param->type !== null) {
			return $param->type instanceof Identifier && $param->type->toLowerString() === 'mixed';
		}

		$doc = $function->getDocComment();
		if ($doc === null || preg_match_all(
			'~@(?:phpstan-|psalm-)?param\s+(\S+)\s+(?:&\s*)?(?:\.\.\.\s*)?\$' . preg_quote(
				$name,
				'~',
			) . '(?![\w\x80-\xff])~',
			$doc->getText(),
			$matches,
		) === 0) {
			return false;
		}

		foreach ($matches[1] as $type) {
			if (!in_array(strtolower($type), ['mixed', 'mixed|null', 'null|mixed', '?mixed'], true)) {
				return false;
			}
		}

		return true;
	}

	// The nodes of a context's body by the variables they may assign, and the variables something else may set there, in
	// the body or a function-like or class in it: a variable no statement assigns is undefined, an array once written,
	// unless a call may write it by reference, a closure capturing it by reference may, or a variable variable,
	// `extract()`, `include` or `eval()` may (true).

	/**
	 * @return array{array<string, list<Node>>, array<string, true>|true}
	 */
	private function memoOf(AddContext $context): array
	{
		if ($this->memo->contains($context)) {
			return $this->memo[$context];
		}

		$assigning = [];
		$elsewhere = [];
		$nested = [];
		$stack = $context->getStatements();
		while ($stack !== []) {
			$node = array_pop($stack);
			if ($node instanceof FunctionLike || $node instanceof ClassLike) {
				$nested[] = $node;

				continue;
			}

			foreach (self::assignedNames($node) as $name => $_) {
				$assigning[$name][] = $node;
			}

			$elsewhere = self::setElsewhere($node, $elsewhere);
			self::pushChildren($node, $stack);
		}

		while ($nested !== []) {
			$node = array_pop($nested);
			$elsewhere = self::setElsewhere($node, $elsewhere);
			self::pushChildren($node, $nested);
		}

		$memo = [$assigning, $elsewhere];
		$this->memo[$context] = $memo;

		return $memo;
	}

	/**
	 * @return array<string, true>
	 */
	private static function assignedNames(Node $node): array
	{
		$names = [];
		if (
			($node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp\Coalesce)
			&& $node->var instanceof Variable
			&& is_string($node->var->name)
		) {
			$names[$node->var->name] = true;
		} elseif (
			(
				$node instanceof Assign
				|| $node instanceof AssignRef
			)
			&& (
				$node->var instanceof List_
				|| $node->var instanceof Array_
			)
		) {
			self::destructuredNames($node->var, $names);
		} elseif ($node instanceof Static_ || $node instanceof Global_) {
			foreach ($node->vars as $var) {
				$variable = $var instanceof StaticVar ? $var->var : $var;
				if ($variable instanceof Variable && is_string($variable->name)) {
					$names[$variable->name] = true;
				}
			}
		} elseif ($node instanceof Foreach_) {
			if ($node->valueVar instanceof Variable && is_string($node->valueVar->name)) {
				$names[$node->valueVar->name] = true;
			} elseif ($node->valueVar instanceof List_ || $node->valueVar instanceof Array_) {
				self::destructuredNames($node->valueVar, $names);
			}
		} elseif ($node instanceof Catch_ && $node->var !== null && is_string($node->var->name)) {
			$names[$node->var->name] = true;
		}

		return $names;
	}

	/**
	 * @param List_|Array_ $node
	 * @param array<string, true> $names
	 */
	private static function destructuredNames(Expr $node, array &$names): void
	{
		foreach ($node->items as $item) {
			if ($item === null) {
				continue;
			}

			if ($item->value instanceof Variable && is_string($item->value->name)) {
				$names[$item->value->name] = true;
			} elseif ($item->value instanceof List_ || $item->value instanceof Array_) {
				self::destructuredNames($item->value, $names);
			}
		}
	}

	/**
	 * @param array<string, true>|true $elsewhere
	 * @return array<string, true>|true
	 */
	private static function setElsewhere(Node $node, $elsewhere)
	{
		if ($elsewhere === true) {
			return true;
		}

		if (
			($node instanceof Variable && !is_string($node->name))
			|| $node instanceof Expr\Include_
			|| $node instanceof Expr\Eval_
			|| (
				$node instanceof FuncCall
				&& $node->name instanceof Name
				&& in_array(strtolower($node->name->getLast()), ['extract', 'parse_str', 'mb_parse_str'], true)
			)
		) {
			return true;
		}

		if ($node instanceof ClosureUse && $node->byRef && is_string($node->var->name)) {
			$elsewhere[$node->var->name] = true;
		} elseif ($node instanceof AssignRef || ($node instanceof ArrayItem && $node->byRef)) {
			$referenced = $node instanceof AssignRef ? $node->expr : $node->value;
			if ($referenced instanceof Variable && is_string($referenced->name)) {
				$elsewhere[$referenced->name] = true;
			}
		} elseif ($node instanceof CallLike) {
			foreach (self::writtenArguments($node) as $name) {
				$elsewhere[$name] = true;
			}
		}

		return $elsewhere;
	}

	// The variables a call may write through a by-reference parameter: one of PHP's own functions only where that
	// parameter is by reference, PHP's own reflection telling, any other call wherever the variable is passed.

	/**
	 * @return list<string>
	 */
	private static function writtenArguments(CallLike $call): array
	{
		$internal = null;
		if ($call instanceof FuncCall && $call->name instanceof Name) {
			$function = self::functionName($call->name);
			foreach ([$function, $call->name->getLast()] as $candidate) {
				if (function_exists($candidate)) {
					$reflection = new ReflectionFunction($candidate);
					$internal = $reflection->isInternal() ? $reflection : null;

					break;
				}
			}
		}

		$written = [];
		foreach (self::arguments($call) as $index => $arg) {
			if ($arg === null || !$arg->value instanceof Variable || !is_string($arg->value->name)) {
				continue;
			}

			if ($internal === null || $arg->name !== null || $arg->unpack) {
				$written[] = $arg->value->name;

				continue;
			}

			$parameters = $internal->getParameters();
			$parameter = $parameters[$index] ?? ($parameters !== [] && $parameters[count($parameters) - 1]->isVariadic()
				? $parameters[count($parameters) - 1]
				: null);
			if ($parameter !== null && $parameter->isPassedByReference()) {
				$written[] = $arg->value->name;
			}
		}

		return $written;
	}

	/**
	 * @param Static_|Global_ $node
	 */
	private static function declares(Node $node, string $name): bool
	{
		foreach ($node->vars as $var) {
			$variable = $var instanceof StaticVar ? $var->var : $var;
			if ($variable instanceof Variable && $variable->name === $name) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param List_|Array_ $node
	 */
	private static function destructures(Expr $node, string $name): bool
	{
		foreach ($node->items as $item) {
			if ($item === null) {
				continue;
			}

			if ($item->value instanceof Variable && $item->value->name === $name) {
				return true;
			}

			if (
				(
					$item->value instanceof List_
					|| $item->value instanceof Array_
				)
				&& self::destructures($item->value, $name)
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<Node> $stack
	 */
	private static function pushChildren(Node $node, array &$stack): void
	{
		foreach ($node->getSubNodeNames() as $subName) {
			// @phpstan-ignore property.dynamicName
			$sub = $node->$subName;
			foreach (is_array($sub) ? $sub : [$sub] as $child) {
				if ($child instanceof Node) {
					$stack[] = $child;
				}
			}
		}
	}

	/**
	 * @param list<string> $prefix
	 * @param list<list<string>> $inner
	 * @return list<list<string>>
	 */
	private static function wrapped(string $kind, array $prefix, array $inner): array
	{
		$wrapped = [];
		foreach ($inner as $origin) {
			if ($origin === ['none']) {
				continue;
			}

			if ($origin[0] === self::ARGUMENTS && $kind !== self::ARGUMENTS) {
				// An element of the arguments array is an argument; the array itself is no object.
				if ($kind === 'dim' || $kind === 'iter') {
					$element = array_slice($origin, 1);
					if (!in_array($element, $wrapped, true)) {
						$wrapped[] = $element;
					}
				}

				continue;
			}

			$origin = [$kind, ...$prefix, ...$origin];
			$wrapped[] = count($origin) > self::MAX_ORIGIN ? ['unknown'] : $origin;
		}

		return $wrapped === [] ? [['none']] : $wrapped;
	}

	/**
	 * @param list<list<string>> $left
	 * @param list<list<string>> $right
	 * @return list<list<string>>
	 */
	private static function union(array $left, array $right): array
	{
		foreach ($right as $origin) {
			if (!in_array($origin, $left, true)) {
				$left[] = $origin;
			}
		}

		if (count($left) > 1) {
			$left = array_values(array_filter($left, static fn (array $origin): bool => $origin !== ['none']));
		}

		return count($left) > self::MAX_ORIGINS ? [['unknown']] : $left;
	}

	// `lookup(X::class)` gives an X where it is Component::lookup(), which is final: the call's name keeps the class.

	/**
	 * @param MethodCall|NullsafeMethodCall $call
	 */
	private static function lookedUpClass(Expr $call): string
	{
		$argument = $call->getRawArgs()[0] ?? null;
		if (
			!$call->name instanceof Identifier
			|| $call->name->toLowerString() !== 'lookup'
			|| !$argument instanceof Arg
			|| $argument->unpack
			|| ($argument->name !== null && $argument->name->toString() !== 'type')
			|| !$argument->value instanceof ClassConstFetch
			|| !$argument->value->class instanceof Name
			|| $argument->value->class->isSpecialClassName()
			|| !$argument->value->name instanceof Identifier
			|| $argument->value->name->toLowerString() !== 'class'
		) {
			return '';
		}

		return ComponentAdd::LOOKUP_SEPARATOR . $argument->value->class->toString();
	}

	// `$this['a']['b']` and `$this->getComponent('a')` of literal names.
	private static function childPath(Expr $expr): ?string
	{
		$segments = [];
		while (true) {
			if ($expr instanceof ArrayDimFetch && ComponentPath::offsetName($expr->dim) !== null) {
				$segments[] = ComponentPath::offsetName($expr->dim);
				$expr = $expr->var;
			} elseif (
				$expr instanceof MethodCall
				&& $expr->name instanceof Identifier
				&& strtolower($expr->name->toString()) === 'getcomponent'
				&& ($expr->getRawArgs()[0] ?? null) instanceof Arg
				&& $expr->getRawArgs()[0]->value instanceof String_
			) {
				$segments[] = $expr->getRawArgs()[0]->value->value;
				$expr = $expr->var;
			} else {
				break;
			}
		}

		return $segments !== [] && $expr instanceof Variable && $expr->name === 'this'
			? implode('-', array_reverse($segments))
			: null;
	}

}
