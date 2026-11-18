<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Closure as PhpClosure;
use OriPhpstan\Nette\Latte\Declarations\PhpDocTypeQualifier;
use OriPhpstan\Nette\Tracing\Compose\Frame;
use OriPhpstan\Nette\Tracing\Dispatch\CallResolver;
use OriPhpstan\Nette\Tracing\Summary\BodyNodes;
use OriPhpstan\Nette\Tracing\Summary\MethodSummaries;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\ErrorSuppress;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Encapsed;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\VarLikeIdentifier;
use PhpParser\NodeFinder;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedParameterReflection;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ArrayType;
use PHPStan\Type\BooleanType;
use PHPStan\Type\CallableType;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\Enum\EnumCaseObjectType;
use PHPStan\Type\ErrorType;
use PHPStan\Type\FileTypeMapper;
use PHPStan\Type\FloatType;
use PHPStan\Type\Generic\TemplateType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\LateResolvableType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StaticType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\TypeTraverser;
use PHPStan\Type\VerbosityLevel;
use function array_key_exists;
use function array_merge;
use function array_values;
use function assert;
use function count;
use function is_int;
use function is_string;
use function ltrim;
use function spl_object_id;
use function strpos;
use function strtolower;

// The type of a value PHP code assigns to a template variable, read from the AST and reflection alone - the same
// whichever scope asks: literals, `new`, casts, operators, properties and methods of `$this` and of what their
// declared types name, functions, and a local assigned once in the same body or a parameter of the method. The
// declaring file of every property, method and function read joins the read set, so an edit of the type there
// recomputes the facts. Anything else is mixed.
final class AssignedValueTyper
{

	private const MAX_DEPTH = 6;

	private const MAX_SHAPE_ITEMS = 32;

	private const SOURCE_EXPR = 'expr';

	private const SOURCE_VALUE = 'value';

	private const SOURCE_KEY = 'key';

	private const SOURCE_STRING = 'string';

	private const SOURCE_ELEMENT = 'element';

	private const SOURCE_NESTED = 'nested';

	private const SOURCE_OFFSET = 'offset';

	// A local passed as an argument (the call, the argument's position or name as the offset): a by-reference
	// parameter leaves its out type in it, one the trace cannot resolve anything.
	private const SOURCE_REFERENCE = 'reference';

	/** @var array<string, true> */
	private array $resolving = [];

	/** @var array<string, Type> */
	private array $provisional = [];

	private ReflectionProvider $reflectionProvider;

	private TemplateRecognizer $recognizer;

	private CallResolver $calls;

	/** @var PhpClosure(string): bool */
	private PhpClosure $isFirstParty;

	/** @var array<string, array<string, list<array{self::SOURCE_*, Expr, Type|null}>|null>> */
	private array $locals = [];

	/** @var array<string, array<string, Type>> */
	private array $declared = [];

	private ?FileTypeMapper $fileTypeMapper;

	private ?MethodSummaries $summaries;

	/**
	 * @param PhpClosure(string): bool $isFirstParty
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		TemplateRecognizer $recognizer,
		CallResolver $calls,
		PhpClosure $isFirstParty,
		?FileTypeMapper $fileTypeMapper = null,
		?MethodSummaries $summaries = null
	)
	{
		$this->summaries = $summaries;
		$this->fileTypeMapper = $fileTypeMapper;
		$this->reflectionProvider = $reflectionProvider;
		$this->recognizer = $recognizer;
		$this->calls = $calls;
		$this->isFirstParty = $isFirstParty;
	}

	/**
	 * @param list<string> $readSet
	 */
	public function typeOf(Expr $expr, Frame $frame, array &$readSet): Type
	{
		return $this->resolve($expr, $frame, $readSet, 0) ?? new MixedType();
	}

	// The type as a PHPDoc type of the template's global namespace: `static` and `$this` as their class, a template
	// type as its bound, anything the description cannot spell back as mixed.
	public static function describe(Type $type): string
	{
		$plain = TypeTraverser::map($type, static function (Type $type, callable $traverse): Type {
			if ($type instanceof StaticType) {
				return $type->getStaticObjectType();
			}

			if ($type instanceof TemplateType) {
				return $traverse($type->getBound());
			}

			if ($type instanceof LateResolvableType) {
				return $traverse($type->resolve());
			}

			// A callable without a signature would be a missing type in the template's own declarations.
			if (
				$type instanceof ErrorType
				|| $type instanceof NeverType
				|| $type instanceof CallableType
				|| ($type instanceof ObjectType && $type->getClassName() === \Closure::class)
			) {
				return new MixedType();
			}

			$traversed = $traverse($type);
			if ($traversed instanceof ArrayType) {
				$item = $traversed->getItemType();

				return $item instanceof MixedType && !$item->isExplicitMixed()
					? new ArrayType($traversed->getKeyType(), new MixedType(true))
					: $traversed;
			}

			return $traversed;
		});

		$description = $plain->describe(VerbosityLevel::typeOnly());
		if (
			strpos($description, '*') !== false
			|| strpos($description, '@') !== false
			|| PhpDocTypeQualifier::parse($description) === null
		) {
			return 'mixed';
		}

		return $description;
	}

	/**
	 * @param list<string> $readSet
	 */
	private function resolve(Expr $expr, Frame $frame, array &$readSet, int $depth): ?Type
	{
		if ($depth > self::MAX_DEPTH) {
			return null;
		}

		if ($expr instanceof Array_) {
			$array = $this->arrayLiteralType($expr, $frame, $readSet, $depth);
			if ($array !== null) {
				return $array;
			}
		}

		$literal = $this->recognizer->literalType($expr);
		if ($literal !== null) {
			return $literal;
		}

		if ($expr instanceof Variable) {
			return $this->variableType($expr, $frame, $readSet, $depth);
		}

		if ($expr instanceof New_) {
			if (!$expr->class instanceof Name) {
				return null;
			}

			$class = $this->namedClass($expr->class, $frame);

			return $class === null ? null : new ObjectType($class->getName());
		}

		if ($expr instanceof Encapsed || $expr instanceof Concat) {
			return new StringType();
		}

		if ($expr instanceof Cast) {
			return self::castType($expr);
		}

		if (
			$expr instanceof BooleanNot
			|| $expr instanceof Isset_
			|| $expr instanceof Empty_
			|| $expr instanceof Instanceof_
			|| $expr instanceof BinaryOp\BooleanAnd
			|| $expr instanceof BinaryOp\BooleanOr
			|| $expr instanceof BinaryOp\LogicalAnd
			|| $expr instanceof BinaryOp\LogicalOr
			|| $expr instanceof BinaryOp\LogicalXor
			|| $expr instanceof BinaryOp\Equal
			|| $expr instanceof BinaryOp\NotEqual
			|| $expr instanceof BinaryOp\Identical
			|| $expr instanceof BinaryOp\NotIdentical
			|| $expr instanceof BinaryOp\Greater
			|| $expr instanceof BinaryOp\GreaterOrEqual
			|| $expr instanceof BinaryOp\Smaller
			|| $expr instanceof BinaryOp\SmallerOrEqual
		) {
			return new BooleanType();
		}

		if ($expr instanceof Ternary) {
			$then = $expr->if === null
				? $this->resolve($expr->cond, $frame, $readSet, $depth + 1)
				: $this->resolve($expr->if, $frame, $readSet, $depth + 1);
			$else = $this->resolve($expr->else, $frame, $readSet, $depth + 1);

			return $then === null || $else === null ? null : TypeCombinator::union($then, $else);
		}

		if ($expr instanceof Coalesce) {
			$left = $this->resolve($expr->left, $frame, $readSet, $depth + 1);
			$right = $this->resolve($expr->right, $frame, $readSet, $depth + 1);

			return $left === null || $right === null
				? null
				: TypeCombinator::union(TypeCombinator::removeNull($left), $right);
		}

		if ($expr instanceof Match_) {
			$types = [];
			foreach ($expr->arms as $arm) {
				$type = $this->resolve($arm->body, $frame, $readSet, $depth + 1);
				if ($type === null) {
					return null;
				}

				$types[] = $type;
			}

			return $types === [] ? null : TypeCombinator::union(...$types);
		}

		if ($expr instanceof ClassConstFetch && $expr->name instanceof Identifier) {
			if (strtolower($expr->name->toString()) === 'class') {
				return new StringType();
			}

			$owner = $expr->class instanceof Name ? $this->namedClass($expr->class, $frame) : null;
			if ($owner === null || !$owner->hasConstant($expr->name->toString())) {
				return null;
			}

			if ($owner->isEnum() && $owner->hasEnumCase($expr->name->toString())) {
				$this->read($owner, $readSet);

				return new EnumCaseObjectType($owner->getName(), $expr->name->toString());
			}

			$constant = $owner->getConstant($expr->name->toString());
			$this->read($constant->getDeclaringClass(), $readSet);

			return $constant->getValueType();
		}

		if ($expr instanceof Assign || $expr instanceof ErrorSuppress) {
			return $this->resolve($expr->expr, $frame, $readSet, $depth + 1);
		}

		if ($expr instanceof ArrayDimFetch) {
			$container = $this->resolve($expr->var, $frame, $readSet, $depth + 1);
			if ($container === null) {
				return null;
			}

			$offset = $expr->dim instanceof String_
				? new ConstantStringType($expr->dim->value)
				: ($expr->dim instanceof Int_ ? new ConstantIntegerType($expr->dim->value) : null);
			if ($offset !== null && $container->hasOffsetValueType($offset)->yes()) {
				return $container->getOffsetValueType($offset);
			}

			return $container->getIterableValueType();
		}

		if (
			$expr instanceof BinaryOp\Plus
			|| $expr instanceof BinaryOp\Minus
			|| $expr instanceof BinaryOp\Mul
			|| $expr instanceof BinaryOp\Div
			|| $expr instanceof BinaryOp\Pow
		) {
			$left = $this->resolve($expr->left, $frame, $readSet, $depth + 1);
			$right = $this->resolve($expr->right, $frame, $readSet, $depth + 1);
			$integers = $left !== null && $right !== null && $left->isInteger()->yes() && $right->isInteger()->yes();

			return $integers && !$expr instanceof BinaryOp\Div
				? new IntegerType()
				: TypeCombinator::union(new IntegerType(), new FloatType());
		}

		if ($expr instanceof BinaryOp\Mod) {
			return new IntegerType();
		}

		if (
			$expr instanceof StaticPropertyFetch
			&& $expr->name instanceof VarLikeIdentifier
			&& $expr->class instanceof Name
		) {
			$owner = $this->namedClass($expr->class, $frame);

			return $owner === null ? null : $this->propertyType($owner, $expr->name->toString(), $readSet);
		}

		if (
			(
				$expr instanceof PropertyFetch
				|| $expr instanceof NullsafePropertyFetch
			)
			&& $expr->name instanceof Identifier
		) {
			$owner = $this->receiverClass($expr->var, $frame, $readSet, $depth);
			if ($owner === null) {
				return null;
			}

			$type = $this->propertyType($owner, $expr->name->toString(), $readSet);

			return $type !== null && $expr instanceof NullsafePropertyFetch ? TypeCombinator::addNull($type) : $type;
		}

		if (($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) && $expr->name instanceof Identifier) {
			$owner = $this->receiverClass($expr->var, $frame, $readSet, $depth);
			if ($owner === null) {
				return null;
			}

			$type = $this->methodReturnType($owner, $expr->name->toString(), $readSet);

			return $type !== null && $expr instanceof NullsafeMethodCall ? TypeCombinator::addNull($type) : $type;
		}

		if ($expr instanceof StaticCall && $expr->name instanceof Identifier) {
			$owner = $this->calls->receiverClass($expr, $frame->getEntryClass(), $frame->getLexicalClass())
				?? ($expr->class instanceof Name ? $this->namedClass($expr->class, $frame) : null);

			return $owner === null ? null : $this->methodReturnType($owner, $expr->name->toString(), $readSet);
		}

		if ($expr instanceof FuncCall && $expr->name instanceof Name) {
			return $this->functionReturnType($expr->name, $readSet);
		}

		return null;
	}

	/**
	 * @param list<string> $readSet
	 */
	private function receiverClass(Expr $expr, Frame $frame, array &$readSet, int $depth): ?ClassReflection
	{
		if ($expr instanceof Variable && $expr->name === 'this') {
			return $frame->isFree() ? null : $frame->getEntryClass();
		}

		$type = $this->resolve($expr, $frame, $readSet, $depth + 1);
		if ($type === null) {
			return null;
		}

		$classNames = TypeCombinator::removeNull($type)->getObjectClassNames();
		if (count($classNames) !== 1 || !$this->recognizer->hasClass($classNames[0])) {
			return null;
		}

		return $this->reflectionProvider->getClass($classNames[0]);
	}

	/**
	 * @param list<string> $readSet
	 */
	private function variableType(Variable $variable, Frame $frame, array &$readSet, int $depth): ?Type
	{
		if (!is_string($variable->name)) {
			return null;
		}

		if ($variable->name === 'this') {
			return $frame->isFree() ? null : new ObjectType($frame->getEntryClass()->getName());
		}

		$declared = $this->declaredOf($frame)[$variable->name] ?? null;
		if ($declared !== null) {
			return $declared;
		}

		$node = $frame->getNode();
		foreach ($node->params as $param) {
			if ($param->var instanceof Variable && $param->var->name === $variable->name) {
				if ($node instanceof ClassMethod) {
					return $this->parameterType($frame, $variable->name, $readSet);
				}

				return $node instanceof Function_
					? $this->functionParameterType($frame->getMethodName(), $variable->name, $readSet)
					: null;
			}
		}

		if (self::captures($node, $variable->name)) {
			$outer = $this->enclosingFrame($frame);
			$captured = $outer === null ? null : $this->variableType($variable, $outer, $readSet, $depth + 1);
			if (!array_key_exists($variable->name, $this->assignmentsOf($frame)) || $captured === null) {
				return $captured;
			}

			$inner = $this->assignedType($variable, $frame, $readSet, $depth);

			return $inner === null ? null : TypeCombinator::union($captured, $inner);
		}

		return $this->assignedType($variable, $frame, $readSet, $depth);
	}

	/**
	 * @param list<string> $readSet
	 */
	private function assignedType(Variable $variable, Frame $frame, array &$readSet, int $depth): ?Type
	{
		if (!is_string($variable->name)) {
			return null;
		}

		$assigned = $this->assignmentsOf($frame)[$variable->name] ?? null;
		if ($assigned === null || $assigned === []) {
			return null;
		}

		$key = $frame->getKey() . "\0" . $variable->name;
		if (isset($this->resolving[$key])) {
			return $this->provisional[$key] ?? null;
		}

		$references = [];
		$others = [];
		foreach ($assigned as $entry) {
			if ($entry[0] === self::SOURCE_REFERENCE) {
				$references[] = $entry;
			} else {
				$others[] = $entry;
			}
		}

		$this->resolving[$key] = true;
		try {
			$types = [];
			$elements = [];
			foreach (array_merge($others, $references) as $index => [$kind, $source, $offset]) {
				// A call the local is handed may be resolved through the local itself (`$grid::helper($grid)`): it reads
				// what the local is assigned.
				if ($index === count($others) && $types !== []) {
					$this->provisional[$key] = TypeCombinator::union(...$types);
				}

				if ($kind === self::SOURCE_STRING) {
					$types[] = new StringType();

					continue;
				}

				if ($kind === self::SOURCE_NESTED) {
					$elements[] = new MixedType();

					continue;
				}

				if ($kind === self::SOURCE_REFERENCE) {
					assert($source instanceof CallLike && $offset !== null);
					$parameter = $this->argumentParameter($source, $offset, $frame, $readSet, $depth);
					if ($parameter === false) {
						continue;
					}

					if ($parameter === null) {
						return null;
					}

					$types[] = $parameter;

					continue;
				}

				$type = $this->resolve($source, $frame, $readSet, $depth + 1);
				if ($type === null) {
					return null;
				}

				if ($kind === self::SOURCE_ELEMENT) {
					$elements[] = $type;

					continue;
				}

				if ($kind === self::SOURCE_VALUE) {
					$type = $type->getIterableValueType();
				} elseif ($kind === self::SOURCE_KEY) {
					$type = $type->getIterableKeyType();
				} elseif ($kind === self::SOURCE_OFFSET && $offset !== null) {
					if (!$type->isOffsetAccessible()->yes()) {
						return null;
					}

					$type = $type->getOffsetValueType($offset);
				}

				$types[] = $type;
			}
		} finally {
			unset($this->resolving[$key], $this->provisional[$key]);
		}

		return $elements === [] ? TypeCombinator::union(...$types) : self::withElements($types, $elements);
	}

	/**
	 * @param list<string> $readSet
	 */
	private function arrayLiteralType(Array_ $array, Frame $frame, array &$readSet, int $depth): ?Type
	{
		if (count($array->items) > self::MAX_SHAPE_ITEMS) {
			return null;
		}

		$builder = ConstantArrayTypeBuilder::createEmpty();
		foreach ($array->items as $item) {
			if ($item->unpack || $item->byRef) {
				return null;
			}

			if ($item->key === null) {
				$key = null;
			} elseif ($item->key instanceof String_) {
				$key = new ConstantStringType($item->key->value);
			} elseif ($item->key instanceof Int_) {
				$key = new ConstantIntegerType($item->key->value);
			} else {
				return null;
			}

			$builder->setOffsetValueType(
				$key,
				$this->resolve($item->value, $frame, $readSet, $depth + 1) ?? new MixedType(),
			);
		}

		return $builder->getArray();
	}

	/**
	 * @param list<Type> $types
	 * @param non-empty-list<Type> $elements
	 */
	private static function withElements(array $types, array $elements): ?Type
	{
		$held = [];
		foreach ($types as $type) {
			if ($type->isNull()->yes()) {
				$held[] = $type;

				continue;
			}

			if (!$type->isArray()->yes()) {
				return null;
			}

			if ($type->isIterableAtLeastOnce()->no()) {
				continue;
			}

			$elements[] = $type->getIterableValueType();
		}

		$held[] = new ArrayType(
			TypeCombinator::union(new IntegerType(), new StringType()),
			TypeCombinator::union(...$elements),
		);

		return TypeCombinator::union(...$held);
	}

	// What a local is assigned anywhere in the body - flow-insensitive, so the type is the union of every value it
	// may hold: an assigned value, the values or keys of a loop over an expression, a concatenation; null for a local
	// bound any other way (by reference, a list, another compound assignment, global or static). A closure's own
	// locals are its own.

	/**
	 * @return array<string, list<array{self::SOURCE_*, Expr, Type|null}>|null>
	 */
	private function assignmentsOf(Frame $frame): array
	{
		$key = $frame->getKey() . "\0" . spl_object_id($frame->getNode());
		if (isset($this->locals[$key])) {
			return $this->locals[$key];
		}

		$node = $frame->getNode();
		$stmts = $node instanceof ArrowFunction ? [$node->expr] : ($node->stmts ?? []);
		$locals = [];
		$nested = [];
		foreach (BodyNodes::find(
			$stmts,
			static fn (Node $candidate): bool => $candidate instanceof Closure,
		) as $closure) {
			if (!$closure instanceof Closure) {
				continue;
			}

			foreach ((new NodeFinder())->find(
				$closure->getStmts(),
				static fn (Node $candidate): bool => true,
			) as $inner) {
				$nested[spl_object_id($inner)] = true;
			}
		}

		$binders = BodyNodes::find(
			$stmts,
			static fn (Node $candidate): bool => $candidate instanceof CallLike
				|| $candidate instanceof Assign
				|| $candidate instanceof AssignRef
				|| $candidate instanceof AssignOp
				|| $candidate instanceof Foreach_
				|| $candidate instanceof List_
				|| $candidate instanceof Global_
				|| $candidate instanceof Static_,
		);
		$destructured = [];
		foreach ($binders as $binder) {
			if ($binder instanceof Assign && ($binder->var instanceof List_ || $binder->var instanceof Array_)) {
				$destructured[spl_object_id($binder->var)] = true;
			}
		}

		foreach ($binders as $binder) {
			if (isset($nested[spl_object_id($binder)]) || isset($destructured[spl_object_id($binder)])) {
				continue;
			}

			$sources = $binder instanceof CallLike ? self::argumentSources($binder) : self::sourcesOf($binder);
			if ($sources !== null) {
				foreach ($sources as [$name, $kind, $source, $offset]) {
					if (!array_key_exists($name, $locals)) {
						$locals[$name] = [];
					}

					if ($locals[$name] !== null) {
						$locals[$name][] = [$kind, $source, $offset];
					}
				}

				continue;
			}

			foreach ((new NodeFinder())->findInstanceOf(self::boundBy($binder), Variable::class) as $bound) {
				if (is_string($bound->name)) {
					$locals[$bound->name] = null;
				}
			}
		}

		return $this->locals[$key] = $locals;
	}

	// A closure's by-value `use` and an arrow function's free variable hold what the enclosing body binds them to.

	/**
	 * @param ClassMethod|Function_|Closure|ArrowFunction $node
	 */
	private static function captures($node, string $name): bool
	{
		if ($node instanceof Closure) {
			foreach ($node->uses as $use) {
				if (!$use->byRef && $use->var->name === $name) {
					return true;
				}
			}

			return false;
		}

		return $node instanceof ArrowFunction && $name !== 'this';
	}

	// The body a closure is written in: the innermost function-like of its file holding it, composed for the same
	// class.
	private function enclosingFrame(Frame $frame): ?Frame
	{
		$closure = $frame->getNode();
		if ($this->summaries === null || (!$closure instanceof Closure && !$closure instanceof ArrowFunction)) {
			return null;
		}

		$file = $frame->getFile();
		$bodies = [];
		foreach ($this->summaries->methodNodesByLine($file) as $method) {
			$bodies[] = [$method, $method->name->toString()];
		}

		foreach ($this->summaries->functionNodes($file) as [$name, $function]) {
			$bodies[] = [$function, $name];
		}

		$script = $this->summaries->scriptNode($file);
		if ($script !== null) {
			$bodies[] = [$script, MethodSummaries::SCRIPT_NAME];
		}

		foreach ($bodies as [$body, $name]) {
			$holders = (new NodeFinder())->find(
				[$body],
				static fn (Node $node): bool => ($node === $body || $node instanceof Closure || $node instanceof ArrowFunction)
					&& $node !== $closure
					&& (new NodeFinder())->findFirst(
						$node instanceof ArrowFunction ? [$node->expr] : ($node->stmts ?? []),
						static fn (Node $inner): bool => $inner === $closure,
					) !== null,
			);
			if ($holders === []) {
				continue;
			}

			$holder = $holders[count($holders) - 1];
			if ($holder instanceof Closure || $holder instanceof ArrowFunction) {
				return new Frame(
					$frame->getEntryClass(),
					$frame->getLexicalClass(),
					'{closure}',
					$file,
					'closure:' . spl_object_id($holder),
					$holder,
					null,
					null,
					$frame->isFree() ? $frame->label() : null,
				);
			}

			if ($holder instanceof ClassMethod) {
				return new Frame(
					$frame->getEntryClass(),
					$frame->getLexicalClass(),
					$name,
					$file,
					$file . ':' . $holder->getStartLine(),
					$holder,
				);
			}

			if ($holder instanceof Function_) {
				return new Frame(
					$frame->getEntryClass(),
					$frame->getLexicalClass(),
					$name,
					$file,
					$file . ':' . ($name === MethodSummaries::SCRIPT_NAME ? $name : (string) $holder->getStartLine()),
					$holder,
					null,
					null,
					$name . '()',
				);
			}
		}

		return null;
	}

	// The locals an inline `@var` of a statement of the body declares, as PHPStan reads them: the declaration wins
	// over what the body assigns.

	/**
	 * @return array<string, Type>
	 */
	private function declaredOf(Frame $frame): array
	{
		$key = $frame->getKey() . "\0" . spl_object_id($frame->getNode());
		if (isset($this->declared[$key])) {
			return $this->declared[$key];
		}

		$declared = [];
		$node = $frame->getNode();
		if ($this->fileTypeMapper === null || $node instanceof ArrowFunction) {
			return $this->declared[$key] = $declared;
		}

		$className = $frame->isFree() ? null : $frame->getLexicalClass()->getName();
		$functionName = $node instanceof Closure || $node->name->toString() === MethodSummaries::SCRIPT_NAME
			? null
			: $frame->getMethodName();
		foreach (BodyNodes::find(
			$node->stmts ?? [],
			static fn (Node $candidate): bool => $candidate instanceof Stmt && $candidate->getDocComment() !== null,
		) as $stmt) {
			$doc = $stmt->getDocComment();
			if ($doc === null || strpos($doc->getText(), '@var') === false) {
				continue;
			}

			$resolved = $this->fileTypeMapper->getResolvedPhpDoc(
				$frame->getFile(),
				$className,
				null,
				$functionName,
				$doc->getText(),
			);
			foreach ($resolved->getVarTags() as $name => $tag) {
				if (!is_string($name)) {
					continue;
				}

				$declared[$name] = isset($declared[$name])
					? TypeCombinator::union($declared[$name], $tag->getType())
					: $tag->getType();
			}
		}

		return $this->declared[$key] = $declared;
	}

	/**
	 * @return list<array{string, self::SOURCE_*, Expr, Type|null}>|null
	 */
	private static function sourcesOf(Node $binder): ?array
	{
		if ($binder instanceof Assign && $binder->var instanceof Variable && is_string($binder->var->name)) {
			return [[$binder->var->name, self::SOURCE_EXPR, $binder->expr, null]];
		}

		if ($binder instanceof Assign && $binder->var instanceof ArrayDimFetch) {
			$root = $binder->var->var;
			$kind = self::SOURCE_ELEMENT;
			while ($root instanceof ArrayDimFetch) {
				$root = $root->var;
				$kind = self::SOURCE_NESTED;
			}

			return $root instanceof Variable && is_string($root->name) && $root->name !== 'this'
				? [[$root->name, $kind, $binder->expr, null]]
				: null;
		}

		if ($binder instanceof Assign && ($binder->var instanceof List_ || $binder->var instanceof Array_)) {
			return self::destructuredSources($binder->var, $binder->expr);
		}

		if (
			($binder instanceof AssignOp\Coalesce || $binder instanceof AssignOp\Concat)
			&& $binder->var instanceof Variable
			&& is_string($binder->var->name)
		) {
			return [[
				$binder->var->name,
				$binder instanceof AssignOp\Concat ? self::SOURCE_STRING : self::SOURCE_EXPR,
				$binder->expr,
				null,
			]];
		}

		if (
			$binder instanceof Foreach_
			&& !$binder->byRef
			&& $binder->valueVar instanceof Variable
			&& is_string($binder->valueVar->name)
			&& ($binder->keyVar === null || ($binder->keyVar instanceof Variable && is_string($binder->keyVar->name)))
		) {
			$sources = [[$binder->valueVar->name, self::SOURCE_VALUE, $binder->expr, null]];
			if ($binder->keyVar instanceof Variable) {
				$sources[] = [$binder->keyVar->name, self::SOURCE_KEY, $binder->expr, null];
			}

			return $sources;
		}

		return null;
	}

	// The locals a call is handed as arguments, which a by-reference parameter may write.

	/**
	 * @return list<array{string, self::SOURCE_*, Expr, Type|null}>
	 */
	private static function argumentSources(CallLike $call): array
	{
		if ($call->isFirstClassCallable()) {
			return [];
		}

		$sources = [];
		foreach ($call->getArgs() as $position => $arg) {
			if (
				!$arg->unpack
				&& $arg->value instanceof Variable
				&& is_string($arg->value->name)
				&& $arg->value->name !== 'this'
			) {
				$sources[] = [
					$arg->value->name,
					self::SOURCE_REFERENCE,
					$call,
					$arg->name === null ? new ConstantIntegerType((int) $position) : new ConstantStringType(
						$arg->name->toString(),
					),
				];
			}
		}

		return $sources;
	}

	// The type a call leaves in a local it is handed: the out type of a by-reference parameter, false for a parameter
	// taking it by value, null when the callee cannot be resolved.

	/**
	 * @param list<string> $readSet
	 * @return Type|false|null
	 */
	private function argumentParameter(CallLike $call, Type $argument, Frame $frame, array &$readSet, int $depth)
	{
		$parameters = $this->calleeParameters($call, $frame, $readSet, $depth);
		if ($parameters === null) {
			return null;
		}

		$values = $argument->getConstantScalarValues();
		$key = count($values) === 1 ? $values[0] : null;
		$parameter = null;
		foreach ($parameters as $index => $candidate) {
			if ($key === $index || $key === $candidate->getName()) {
				$parameter = $candidate;
			}
		}

		$last = $parameters[count($parameters) - 1] ?? null;
		if ($parameter === null && is_int($key) && $last !== null && $last->isVariadic()) {
			$parameter = $last;
		}

		if ($parameter === null || $parameter->passedByReference()->no()) {
			return false;
		}

		return ($parameter instanceof ExtendedParameterReflection ? $parameter->getOutType() : null)
			?? $parameter->getType();
	}

	/**
	 * @param list<string> $readSet
	 * @return list<ParameterReflection>|null
	 */
	private function calleeParameters(CallLike $call, Frame $frame, array &$readSet, int $depth): ?array
	{
		if ($call instanceof FuncCall) {
			if (!$call->name instanceof Name) {
				return null;
			}

			foreach ([$call->name->getAttribute('namespacedName'), $call->name] as $candidate) {
				if (!$candidate instanceof Name) {
					continue;
				}

				$name = new FullyQualified($candidate->toString());
				if ($this->reflectionProvider->hasFunction($name, null)) {
					$function = $this->reflectionProvider->getFunction($name, null);
					$file = $function->getFileName();
					if ($file !== null && ($this->isFirstParty)($file)) {
						$readSet[] = $file;
					}

					return $function->getVariants()[0]->getParameters();
				}
			}

			return null;
		}

		if ($call instanceof New_) {
			$class = $call->class instanceof Name ? $this->namedClass($call->class, $frame) : null;
			$method = '__construct';
		} elseif ($call instanceof StaticCall) {
			$class = $call->class instanceof Name
				? $this->namedClass($call->class, $frame)
				: $this->receiverClass($call->class, $frame, $readSet, $depth + 1);
			$method = $call->name instanceof Identifier ? $call->name->toString() : null;
		} elseif ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) {
			$class = $this->receiverClass($call->var, $frame, $readSet, $depth + 1);
			$method = $call->name instanceof Identifier ? $call->name->toString() : null;
		} else {
			return null;
		}

		if ($class === null || $method === null) {
			return null;
		}

		if (!$class->hasNativeMethod($method)) {
			return $call instanceof New_ ? [] : null;
		}

		$reflection = $class->getNativeMethod($method);
		$this->read($reflection->getDeclaringClass(), $readSet);

		return $reflection->getVariants()[0]->getParameters();
	}

	/**
	 * @param List_|Array_ $target
	 * @return list<array{string, self::SOURCE_*, Expr, Type|null}>|null
	 */
	private static function destructuredSources(Expr $target, Expr $value): ?array
	{
		$sources = [];
		$position = 0;
		foreach ($target->items as $item) {
			if ($item === null) {
				$position++;

				continue;
			}

			if ($item->byRef || $item->unpack || !$item->value instanceof Variable || !is_string($item->value->name)) {
				return null;
			}

			if ($item->key === null) {
				$offset = new ConstantIntegerType($position++);
			} elseif ($item->key instanceof String_) {
				$offset = new ConstantStringType($item->key->value);
			} elseif ($item->key instanceof Int_) {
				$offset = new ConstantIntegerType($item->key->value);
			} else {
				return null;
			}

			$sources[] = [$item->value->name, self::SOURCE_OFFSET, $value, $offset];
		}

		return $sources;
	}

	/**
	 * @return list<Node>
	 */
	private static function boundBy(Node $binder): array
	{
		if ($binder instanceof Assign || $binder instanceof AssignRef || $binder instanceof AssignOp) {
			return [$binder->var];
		}

		if ($binder instanceof Foreach_) {
			return $binder->keyVar === null ? [$binder->valueVar] : [$binder->keyVar, $binder->valueVar];
		}

		if ($binder instanceof List_) {
			return [$binder];
		}

		if ($binder instanceof Global_) {
			return array_values($binder->vars);
		}

		return $binder instanceof Static_ ? array_values($binder->vars) : [];
	}

	/**
	 * @param list<string> $readSet
	 */
	private function parameterType(Frame $frame, string $name, array &$readSet): ?Type
	{
		$class = $frame->getLexicalClass();
		if (!$class->hasNativeMethod($frame->getMethodName())) {
			return null;
		}

		$this->read($class, $readSet);
		foreach ($class->getNativeMethod($frame->getMethodName())->getVariants()[0]->getParameters() as $parameter) {
			if ($parameter->getName() === $name) {
				return $parameter->getType();
			}
		}

		return null;
	}

	/**
	 * @param list<string> $readSet
	 */
	private function functionParameterType(string $functionName, string $name, array &$readSet): ?Type
	{
		$fqn = new FullyQualified($functionName);
		if (!$this->reflectionProvider->hasFunction($fqn, null)) {
			return null;
		}

		$function = $this->reflectionProvider->getFunction($fqn, null);
		$file = $function->getFileName();
		if ($file !== null && ($this->isFirstParty)($file)) {
			$readSet[] = $file;
		}

		foreach ($function->getVariants()[0]->getParameters() as $parameter) {
			if ($parameter->getName() === $name) {
				return $parameter->getType();
			}
		}

		return null;
	}

	/**
	 * @param list<string> $readSet
	 */
	private function propertyType(ClassReflection $owner, string $property, array &$readSet): ?Type
	{
		$this->read($owner, $readSet);
		$declaring = $owner;
		while (!$declaring->hasNativeProperty($property)) {
			$declaring = $declaring->getParentClass();
			if ($declaring === null) {
				return null;
			}
		}

		$reflection = $declaring->getNativeProperty($property);
		$this->read($reflection->getDeclaringClass(), $readSet);

		return $reflection->getReadableType();
	}

	/**
	 * @param list<string> $readSet
	 */
	private function methodReturnType(ClassReflection $owner, string $method, array &$readSet): ?Type
	{
		$this->read($owner, $readSet);
		$declaring = $owner;
		while (!$declaring->hasNativeMethod($method)) {
			$declaring = $declaring->getParentClass();
			if ($declaring === null) {
				return null;
			}
		}

		$reflection = $declaring->getNativeMethod($method);
		$this->read($reflection->getDeclaringClass(), $readSet);

		return $reflection->getVariants()[0]->getReturnType();
	}

	/**
	 * @param list<string> $readSet
	 */
	private function functionReturnType(Name $name, array &$readSet): ?Type
	{
		if (!$this->reflectionProvider->hasFunction($name, null)) {
			return null;
		}

		$function = $this->reflectionProvider->getFunction($name, null);
		$file = $function->getFileName();
		if ($file !== null && ($this->isFirstParty)($file)) {
			$readSet[] = $file;
		}

		return $function->getVariants()[0]->getReturnType();
	}

	private function namedClass(Name $name, Frame $frame): ?ClassReflection
	{
		$lower = strtolower($name->toString());
		if ($lower === 'self') {
			return $frame->getLexicalClass();
		}

		if ($lower === 'static') {
			return $frame->getEntryClass();
		}

		if ($lower === 'parent') {
			return $frame->getLexicalClass()->getParentClass();
		}

		$fqcn = ltrim($name->toString(), '\\');

		return $this->recognizer->hasClass($fqcn) ? $this->reflectionProvider->getClass($fqcn) : null;
	}

	private static function castType(Cast $cast): ?Type
	{
		if ($cast instanceof Cast\String_) {
			return new StringType();
		}

		if ($cast instanceof Cast\Int_) {
			return new IntegerType();
		}

		if ($cast instanceof Cast\Double) {
			return new FloatType();
		}

		if ($cast instanceof Cast\Bool_) {
			return new BooleanType();
		}

		return $cast instanceof Cast\Array_ ? new ArrayType(new MixedType(), new MixedType()) : null;
	}

	// First-party declaring files only: a vendor declaration changes with the installed packages.

	/**
	 * @param list<string> $readSet
	 */
	private function read(ClassReflection $class, array &$readSet): void
	{
		foreach ([$class, ...$class->getParents()] as $declaring) {
			$file = $declaring->getFileName();
			if ($file !== null && ($this->isFirstParty)($file)) {
				$readSet[] = $file;
			}
		}
	}

}
