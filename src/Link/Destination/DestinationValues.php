<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Link\Destination;

use OriPhpstan\Nette\Support\PassedArguments;
use OriPhpstan\Trace\Facts\Reason;
use OriPhpstan\Trace\Facts\StoppingPoint;
use OriPhpstan\Trace\Facts\Tier;
use OriPhpstan\Trace\Facts\VariableEffect;
use OriPhpstan\Trace\Facts\VariableEffects;
use OriPhpstan\Trace\Hierarchy\Finality;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ParametersAcceptorSelector;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use function array_diff_key;
use function array_keys;
use function array_map;
use function count;
use function end;
use function is_string;

/**
 * The constant strings a destination may be: by its type, else by the returns of the methods giving it and the
 * assignments of a local.
 */
final class DestinationValues
{

	/** The most destinations of one link judged. */
	public const LIMIT = 32;

	public const TIP = 'Type the destination as the constant strings it may be (\'Shop:default\'|\'Shop:detail\', at most '
		. self::LIMIT . ') to check the link.';

	private const DEPTH = 8;

	private Parser $parser;

	private ReflectionProvider $reflectionProvider;

	private Finality $finality;

	private PassedArguments $arguments;

	/** @var array<string, true> */
	private array $assumptions = [];

	/** @var array<string, true> the methods being read */
	private array $reading = [];

	public function __construct(Parser $parser, ReflectionProvider $reflectionProvider, Finality $finality)
	{
		$this->parser = $parser;
		$this->reflectionProvider = $reflectionProvider;
		$this->finality = $finality;
		$this->arguments = new PassedArguments($reflectionProvider);
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 * @return array{non-empty-list<string>, list<string>}|null the values and the tips of the closed project they rest
	 *     on; null where the destination may be another string or one of more than LIMIT
	 */
	public function of(Expr $destination, Scope $scope): ?array
	{
		$this->assumptions = [];
		$this->reading = [];
		$class = $scope->getClassReflection();
		$values = $this->values($destination, new DestinationBody($class, $class, null, null, $scope), $scope, 0);

		return $values === null || $values === []
			? null
			: [array_map('strval', array_keys($values)), array_keys($this->assumptions)];
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 * @return array<string, true>|null the strings, none where the expression gives no string; null where not known
	 */
	private function values(Expr $expr, DestinationBody $body, Scope $scope, int $depth): ?array
	{
		if ($depth > self::DEPTH) {
			return null;
		}

		if ($expr instanceof Throw_) {
			return [];
		}

		$known = self::strings($this->typeOf($expr, $body, $scope));
		if ($known !== null) {
			return $known;
		}

		$depth++;
		if ($expr instanceof Ternary) {
			$then = $this->values($expr->if ?? $expr->cond, $body, $scope, $depth);
			$else = $this->values($expr->else, $body, $scope, $depth);
			if ($then === null || $else === null) {
				return null;
			}

			if ($expr->if === null) {
				$then = array_diff_key($then, ['' => true, '0' => true]);
			}

			return count($then + $else) > self::LIMIT ? null : $then + $else;
		}

		if ($expr instanceof Coalesce) {
			return $this->each([$expr->left, $expr->right], $body, $scope, $depth);
		}

		if ($expr instanceof Match_) {
			$arms = [];
			foreach ($expr->arms as $arm) {
				$arms[] = $arm->body;
			}

			return $this->each($arms, $body, $scope, $depth);
		}

		if ($expr instanceof Concat) {
			return self::joined(
				$this->values($expr->left, $body, $scope, $depth),
				$this->values($expr->right, $body, $scope, $depth),
			);
		}

		if ($expr instanceof Variable) {
			return $this->assigned($expr, $body, $scope, $depth);
		}

		return $expr instanceof MethodCall || $expr instanceof NullsafeMethodCall || $expr instanceof StaticCall
			? $this->returned($expr, $body, $scope, $depth)
			: null;
	}

	/**
	 * @return array<string, true>|null
	 */
	private static function strings(?Type $type): ?array
	{
		if ($type === null) {
			return null;
		}

		if ($type->isString()->no()) {
			return [];
		}

		$string = TypeCombinator::intersect($type, new StringType());
		$constants = $string->getConstantStrings();
		if (
			$constants === []
			|| count($constants) > self::LIMIT
			|| !TypeCombinator::union(...$constants)->isSuperTypeOf($string)->yes()
		) {
			return null;
		}

		$strings = [];
		foreach ($constants as $constant) {
			$strings[$constant->getValue()] = true;
		}

		return $strings;
	}

	/**
	 * The type of an expression: PHPStan's where the link is made, else of what needs no scope.
	 *
	 * @param Scope&DependencyTracker $scope
	 */
	private function typeOf(Expr $expr, DestinationBody $body, Scope $scope): ?Type
	{
		if ($body->getScope() !== null) {
			return $body->getScope()->getType($expr);
		}

		if ($expr instanceof String_) {
			return new ConstantStringType($expr->value);
		}

		if ($expr instanceof ConstFetch) {
			return $expr->name->toLowerString() === 'null' ? new NullType() : null;
		}

		if ($expr instanceof ClassConstFetch) {
			return $this->constant($expr, $body, $scope);
		}

		if ($expr instanceof PropertyFetch) {
			return $expr->name instanceof Identifier && $expr->name->toString() === 'value'
				? $this->backingValue($expr->var, $body, $scope)
				: null;
		}

		if (!$expr instanceof Variable || !is_string($expr->name)) {
			return null;
		}

		if ($expr->name === 'this') {
			return $body->getObject() === null ? null : new ObjectType($body->getObject()->getName());
		}

		foreach ($this->writes($expr, $body, $scope) ?? [null] as $write) {
			if ($write === null || !$write->getReason()->is(Reason::PARAMETER)) {
				return null;
			}
		}

		return $body->parameterType($expr->name);
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	private function constant(ClassConstFetch $fetch, DestinationBody $body, Scope $scope): ?Type
	{
		$class = $fetch->class instanceof Name ? $this->named($fetch->class, $body) : null;
		if ($class === null || !$fetch->name instanceof Identifier || !$class->hasConstant($fetch->name->toString())) {
			return null;
		}

		$scope->trackClassDependency($class->getName());
		$constant = $class->getConstant($fetch->name->toString());
		$scope->trackClassDependency($constant->getDeclaringClass()->getName());

		return $constant->getValueType();
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 */
	private function backingValue(Expr $case, DestinationBody $body, Scope $scope): ?Type
	{
		if (!$case instanceof ClassConstFetch || !$case->class instanceof Name || !$case->name instanceof Identifier) {
			return null;
		}

		$enum = $this->named($case->class, $body);
		if ($enum === null || !$enum->isEnum() || !$enum->hasEnumCase($case->name->toString())) {
			return null;
		}

		$scope->trackClassDependency($enum->getName());

		return $enum->getEnumCase($case->name->toString())->getBackingValueType();
	}

	/**
	 * The class a name other than `static` stands for.
	 */
	private function named(Name $name, DestinationBody $body): ?ClassReflection
	{
		$lexical = $body->getLexical();
		switch ($name->toLowerString()) {
			case 'static':
				return null;
			case 'self':
				return $lexical;
			case 'parent':
				return $lexical === null ? null : $lexical->getParentClass();
			default:
				return $this->reflectionProvider->hasClass($name->toString())
					? $this->reflectionProvider->getClass($name->toString())
					: null;
		}
	}

	/**
	 * @param list<Expr> $exprs
	 * @param Scope&DependencyTracker $scope
	 * @return array<string, true>|null
	 */
	private function each(array $exprs, DestinationBody $body, Scope $scope, int $depth): ?array
	{
		$values = [];
		foreach ($exprs as $expr) {
			$some = $this->values($expr, $body, $scope, $depth);
			if ($some === null) {
				return null;
			}

			$values += $some;
		}

		return count($values) > self::LIMIT ? null : $values;
	}

	/**
	 * @param array<string, true>|null $starts
	 * @param array<string, true>|null $ends
	 * @return array<string, true>|null
	 */
	private static function joined(?array $starts, ?array $ends): ?array
	{
		if ($starts === null || $ends === null || $starts === [] || $ends === []
			|| count($starts) * count($ends) > self::LIMIT) {
			return null;
		}

		$joined = [];
		foreach (array_keys($starts) as $start) {
			foreach (array_keys($ends) as $end) {
				$joined[$start . $end] = true;
			}
		}

		return $joined;
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 * @return array<string, true>|null
	 */
	private function assigned(Variable $variable, DestinationBody $body, Scope $scope, int $depth): ?array
	{
		if ($body->getScope() !== null) {
			[$variable, $body] = $this->inSource($variable, $body->getScope());
			if ($variable === null) {
				return null;
			}
		}

		$values = [];
		foreach ($this->writes($variable, $body, $scope) ?? [null] as $write) {
			if ($write === null) {
				return null;
			}

			$assign = $write->getPoint()->getNode();
			if ($write->getReason()->is(Reason::PARAMETER)) {
				$some = self::strings($body->parameterType((string) $write->getName()));
			} elseif (
				$write->getKind() === VariableEffect::WRITE
				&& $write->getReason()->is(Reason::ASSIGN)
				&& $assign instanceof Assign
				&& $assign->var instanceof Variable
			) {
				$some = $this->values($assign->expr, $body, $scope, $depth);
			} else {
				return null;
			}

			if ($some === null) {
				return null;
			}

			$values += $some;
		}

		return count($values) > self::LIMIT ? null : $values;
	}

	/**
	 * The writes that may be the last before the variable is read.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @return non-empty-list<VariableEffect>|null null where another write may be
	 */
	private function writes(Variable $variable, DestinationBody $body, Scope $scope): ?array
	{
		$effects = $body->getEffects();
		if ($effects === null || !is_string($variable->name)) {
			return null;
		}

		$flow = $effects->flow();
		if ($flow->isOpen() || !$flow->knows($variable)) {
			return null;
		}

		$writes = $flow->reachingWrites(
			$variable,
			$variable->name,
			$this->arguments->assumptions(
				$effects,
				$variable->name,
				$body->getLexical(),
				static function (string $file) use ($scope): void {
					$scope->trackFileDependency($file);
				},
			),
			true,
		);
		$reaching = $writes->getEffects();

		return $writes->getPartial() !== [] || $writes->getUndefined() !== Tier::NEVER || $reaching === []
			? null
			: $reaching;
	}

	/**
	 * The variable of a scope and the body it stands in, as their source is parsed.
	 *
	 * @return array{Variable|null, DestinationBody}
	 */
	private function inSource(Variable $variable, Scope $scope): array
	{
		$class = $scope->getClassReflection();
		$trait = $scope->isInTrait() ? $scope->getTraitReflection() : null;
		$file = $trait === null ? $scope->getFile() : $trait->getFileName();
		$position = $variable->getStartFilePos();
		$finder = new NodeFinder();
		$functions = $file === null || $position < 0 ? [] : $finder->find(
			$this->parser->parseFile($file),
			static fn (Node $node): bool => $node->getStartFilePos() <= $position && $node->getEndFilePos() >= $position
				&& ($node instanceof ClassMethod || $node instanceof Function_ || $node instanceof Closure
					|| $node instanceof ArrowFunction),
		);
		$function = end($functions);
		if (
			!$function instanceof ClassMethod && !$function instanceof Function_ && !$function instanceof Closure
			&& !$function instanceof ArrowFunction
		) {
			return [null, new DestinationBody($class, $class, null, null)];
		}

		$found = $finder->findFirst(
			[$function],
			static fn (Node $node): bool => $node instanceof Variable
				&& $node->getStartFilePos() === $position
				&& $node->name === $variable->name,
		);
		$variants = $scope->getFunction() !== null && ($function instanceof ClassMethod || $function instanceof Function_)
			? $scope->getFunction()->getVariants()
			: [];

		return [
			$found instanceof Variable ? $found : null,
			new DestinationBody($class, $class, VariableEffects::of($function), $variants[0] ?? null),
		];
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @param Scope&DependencyTracker $scope
	 * @return array<string, true>|null
	 */
	private function returned(Expr $call, DestinationBody $body, Scope $scope, int $depth): ?array
	{
		if (!$call->name instanceof Identifier || $call->isPartialFunctionApplication()) {
			return null;
		}

		$name = $call->name->toString();
		$receivers = $call instanceof StaticCall
			? $this->staticReceiver($call, $body)
			: $this->receivers($call->var, $name, $body, $scope);
		$values = [];
		foreach ($receivers as [$class, $object, $exact]) {
			$some = $this->returnedBy($class, $object, $exact, $name, $scope, $depth);
			if ($some === null) {
				return null;
			}

			$values += $some;
		}

		return $receivers === [] || count($values) > self::LIMIT ? null : $values;
	}

	/**
	 * @return list<array{ClassReflection, ClassReflection, bool}> the class the method is looked up in, the class of the
	 *     object it runs on and whether no subclass can override the method for the call; none where not known
	 */
	private function staticReceiver(StaticCall $call, DestinationBody $body): array
	{
		$object = $body->getObject();
		if (!$call->class instanceof Name) {
			return [];
		}

		if ($call->class->toLowerString() === 'static') {
			return $object === null ? [] : [[$object, $object, false]];
		}

		$class = $this->named($call->class, $body);

		return $class === null
			? []
			: [[$class, $object !== null && $object->is($class->getName()) ? $object : $class, true]];
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 * @return list<array{ClassReflection, ClassReflection, bool}> as of staticReceiver()
	 */
	private function receivers(Expr $object, string $method, DestinationBody $body, Scope $scope): array
	{
		$type = $this->typeOf($object, $body, $scope);
		$lexical = $body->getLexical();
		$receivers = [];
		foreach ($type === null ? [] : $type->getObjectClassReflections() as $class) {
			$own = $lexical !== null
				&& $class->is($lexical->getName())
				&& $lexical->hasNativeMethod($method)
				&& $lexical->getNativeMethod($method)->isPrivate();
			$receivers[] = $own ? [$lexical, $class, true] : [$class, $class, false];
		}

		return $receivers;
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 * @return array<string, true>|null
	 */
	private function returnedBy(
		ClassReflection $class,
		ClassReflection $object,
		bool $exact,
		string $name,
		Scope $scope,
		int $depth
	): ?array
	{
		if (!$class->hasNativeMethod($name)) {
			return null;
		}

		$scope->trackClassDependency($class->getName());
		$method = $class->getNativeMethod($name);
		$signature = ParametersAcceptorSelector::combineAcceptors($method->getVariants());
		$declared = self::strings($signature->getReturnType());
		if ($declared !== null) {
			return $declared;
		}

		if (!$exact) {
			$finality = $this->finality->ofMethod($class, $name, $scope->getFile(), $scope);
			if (!$finality->isFinal()) {
				return null;
			}

			if ($finality->getTip() !== null) {
				$this->assumptions[$finality->getTip()] = true;
			}
		}

		$native = $class->getNativeReflection()->getMethod($name);
		$file = $native->getFileName();
		$key = $file . ':' . $native->getStartLine() . ':' . $object->getName();
		if ($file === false || isset($this->reading[$key])) {
			return null;
		}

		$scope->trackFileDependency($file);
		$node = $this->methodAt($file, $native->getStartLine());
		if ($node === null) {
			return null;
		}

		$effects = VariableEffects::of($node);
		$returns = [];
		foreach ($effects->flow()->stoppingPoints() as $stop) {
			$return = $stop->getNode();
			if (
				$stop->getKind() === StoppingPoint::RETURN
				&& $stop->getRuns() !== Tier::NEVER
				&& $return instanceof Return_
				&& $return->expr !== null
			) {
				$returns[] = $return->expr;
			}
		}

		$this->reading[$key] = true;
		$values = $this->each(
			$returns,
			new DestinationBody($object, $method->getDeclaringClass(), $effects, $signature),
			$scope,
			$depth,
		);
		unset($this->reading[$key]);

		return $values;
	}

	/**
	 * @param int|false $line
	 */
	private function methodAt(string $file, $line): ?ClassMethod
	{
		$methods = (new NodeFinder())->find(
			$this->parser->parseFile($file),
			static fn (Node $node): bool => $node instanceof ClassMethod && $node->getStartLine() === $line,
		);

		return count($methods) === 1 && $methods[0] instanceof ClassMethod && $methods[0]->stmts !== null
			? $methods[0]
			: null;
	}

}
