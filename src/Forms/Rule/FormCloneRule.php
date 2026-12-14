<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\ComponentModel\Container as ComponentContainer;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;
use Nette\NotImplementedException;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Tree\ClonedChildren;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Analyzer\CalleeShapeResolver;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\Effects\Selection;
use OriPhpstan\Trace\Facts\Reason;
use OriPhpstan\Trace\Facts\Tier;
use OriPhpstan\Trace\Facts\VariableEffects;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\NodeFinder;
use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function count;
use function implode;
use function is_string;
use function sprintf;
use function strncmp;
use function strpos;
use function strtolower;

// nette/forms' Container::__clone() throws on every supported line (FormCloneVendorTest): a clone of a form, a container
// or a replicator always throws, unless a __clone() on the way does not call its parent's; a component-model container
// clones its attached children, so a control that may hold a form may throw, and throws where the component trace proves
// a form attached to it, or under its children, at the clone.

/**
 * @implements MultipleNodeTypesRule<Expr>
 */
final class FormCloneRule implements MultipleNodeTypesRule
{

	private const IDENTIFIER = 'orisai.nette.forms.cloneNotSupported';

	private const POSSIBLY_IDENTIFIER = 'orisai.nette.forms.possiblyCloneNotSupported';

	private const CERTAIN = 'certain';

	private const POSSIBLE = 'possible';

	private bool $enabled;

	private ContainerModel $model;

	private CalleeShapeResolver $methods;

	private ReflectionProvider $reflectionProvider;

	private ClonedChildren $clonedChildren;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ContainerModel $model,
		Parser $parser,
		FormShapeCache $cache,
		ReflectionProvider $reflectionProvider,
		ClonedChildren $clonedChildren
	)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->model = $model;
		$this->methods = new CalleeShapeResolver($parser, $reflectionProvider, $cache);
		$this->reflectionProvider = $reflectionProvider;
		$this->clonedChildren = $clonedChildren;
	}

	public function getNodeType(): string
	{
		return Expr::class;
	}

	public function getNodeTypes(): array
	{
		return [Clone_::class, FuncCall::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		$cloned = $this->enabled ? self::cloned($node) : null;
		if ($cloned === null) {
			return [];
		}

		return $this->model->trackDependencies(
			$scope,
			fn (): array => $this->errors($node, $cloned, $scope),
		);
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function errors(Expr $node, Expr $cloned, Scope $scope): array
	{
		$type = $scope->getType($cloned);
		[$verdict, $controls, $byControls] = $this->verdict($type, $scope);
		$classes = $type->getObjectClassNames();
		$attached = $verdict !== self::CERTAIN ? $this->attachedForms($node, $classes, $scope) : null;
		$deferred = $verdict !== self::CERTAIN && $attached === null
			? $this->waitingForms($node, $classes, $scope)
			: null;
		$waiting = $deferred === null || $deferred[0] === null ? null : [$deferred[0], $deferred[1], $deferred[2]];
		$constructed = $verdict !== self::CERTAIN && $attached === null && $waiting === null
			? $this->constructedForms($node, $classes, $scope)
			: null;
		$monitoring = $verdict !== self::CERTAIN && $attached === null && $waiting === null && $constructed === null
			? $this->monitoringForms($node, $cloned, $classes, $scope)
			: null;
		if (
			(
				$verdict === null
				&& $attached === null
				&& $waiting === null
				&& $constructed === null
				&& $monitoring === null
			)
			|| $this->caught($node, $scope)
		) {
			return [];
		}

		$described = $classes === [] ? IComponent::class : implode('|', $classes);
		if ($waiting !== null) {
			if ($scope instanceof CollectedDataEmitter) {
				$scope->emitCollectedData(
					PendingGuardedCloneCollector::class,
					[$node->getStartLine(), $described, $waiting[0], $waiting[1], $waiting[2], $verdict !== null],
				);
			}

			return [];
		}

		if ($constructed !== null) {
			$this->pendConstructed($node, $described, $classes, $constructed, $scope);

			return [];
		}

		if ($monitoring !== null && !$monitoring[1]) {
			return [
				RuleErrorBuilder::message(sprintf(
					'Cloning %s may throw %s: nette/forms does not support cloning a form or container.',
					$described,
					NotImplementedException::class,
				))
					->identifier(self::POSSIBLY_IDENTIFIER)
					->tip(sprintf(
						'A component-model container clones its attached children, and %s monitoring it is attached under it when the callback runs, through children not known to clone theirs.',
						implode(' or ', $monitoring[0]),
					))
					->build(),
			];
		}

		if ($monitoring !== null) {
			return [
				RuleErrorBuilder::message(sprintf(
					'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
					$described,
					NotImplementedException::class,
				))
					->identifier(self::IDENTIFIER)
					->tip(sprintf(
						'A component-model container clones its attached children, and %s monitoring it is attached to it when the callback runs.',
						implode(' or ', $monitoring[0]),
					))
					->build(),
			];
		}

		if ($attached !== null) {
			return [
				RuleErrorBuilder::message(sprintf(
					'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
					$described,
					NotImplementedException::class,
				))
					->identifier(self::IDENTIFIER)
					->tip(sprintf(
						'A component-model container clones its attached children, and %s is attached to it here on every path.',
						implode(' or ', $attached),
					))
					->build(),
			];
		}

		if ($verdict === self::CERTAIN) {
			return [
				RuleErrorBuilder::message(sprintf(
					'Cloning %s throws %s: nette/forms does not support cloning a form or container.',
					$described,
					NotImplementedException::class,
				))
					->identifier(self::IDENTIFIER)
					->build(),
			];
		}

		// The class-level answer stands for what the trace would hold, and the trace proves no path reaches the clone.
		if ($byControls && $this->clonedChildren->refusedAt($node, $cloned, $scope)) {
			return [];
		}

		return [
			RuleErrorBuilder::message(sprintf(
				'Cloning %s may throw %s: nette/forms does not support cloning a form or container.',
				$described,
				NotImplementedException::class,
			))
				->identifier(self::POSSIBLY_IDENTIFIER)
				->tip($controls
					? 'A component-model container clones its attached children, and a form may be one of them'
						. ($deferred === null || $deferred[3] === [] ? '.' : ': ' . implode('; ', $deferred[3]) . '.')
					: 'The object may be a form or a container of one.')
				->build(),
		];
	}

	// Whether code outside the class removes the form is known only once every file is analysed: the clone is judged at
	// the end of the run by the removals collected (TypedCloneJudgementRule).

	/**
	 * @param list<string> $classes
	 * @param array{non-empty-list<string>, list<string>} $constructed
	 */
	private function pendConstructed(
		Expr $node,
		string $described,
		array $classes,
		array $constructed,
		Scope $scope
	): void
	{
		if (!$scope instanceof CollectedDataEmitter) {
			return;
		}

		[$forms, $between] = $constructed;
		$scope->emitCollectedData(
			PendingTypedCloneCollector::class,
			[
				$node->getStartLine(),
				$described,
				$forms,
				$classes,
				$this->clonedChildren->described([...$classes, ...$between]),
				$this->clonedChildren->described([...$forms, ...$between]),
				$classes === [] ? [] : $this->clonedChildren->constructionTips($classes, $scope),
			],
		);
	}

	private static function cloned(Node $node): ?Expr
	{
		if ($node instanceof Clone_) {
			return $node->expr;
		}

		if (
			!$node instanceof FuncCall
			|| !$node->name instanceof Name
			|| $node->name->toLowerString() !== 'clone'
			|| $node->isFirstClassCallable()
			|| $node->isPartialFunctionApplication()
		) {
			return null;
		}

		$first = $node->getArgs()[0] ?? null;

		return $first === null || $first->unpack ? null : $first->value;
	}

	/**
	 * @return array{self::CERTAIN|self::POSSIBLE|null, bool, bool} the verdict, whether a possible one comes from a
	 * component-model container's children, and whether from them alone
	 */
	private function verdict(Type $type, Scope $scope): array
	{
		$forms = new ObjectType(Container::class);
		$classes = $type->getObjectClassNames();
		if ($classes === []) {
			return [
				(new ObjectType(IComponent::class))->isSuperTypeOf($type)->yes() && $forms->isSuperTypeOf(
					$type,
				)->maybe()
					? self::POSSIBLE
					: null,
				false,
				false,
			];
		}

		$certain = 0;
		$possible = false;
		$controls = false;
		$otherwise = false;
		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				continue;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			if ($reflection->is(Container::class)) {
				$reaches = $this->reaches($reflection, Container::class);
				if ($reaches === true) {
					$certain++;
				} elseif ($reaches === null) {
					$possible = true;
					$otherwise = true;
				}

				continue;
			}

			if ($reflection->is(ComponentContainer::class)) {
				if (
					$this->mayHoldForm($reflection, $scope)
					&& $this->reaches(
						$reflection,
						ComponentContainer::class,
					) !== false
				) {
					$possible = true;
					$controls = true;
				}

				continue;
			}

			if (
				$reflection->isInterface()
				&& $reflection->is(IComponent::class)
				&& $forms->isSuperTypeOf(new ObjectType($class))->maybe()
			) {
				$possible = true;
				$otherwise = true;
			}
		}

		if ($certain === count($classes)) {
			return [self::CERTAIN, false, false];
		}

		return [$certain > 0 || $possible ? self::POSSIBLE : null, $controls, $controls && !$otherwise && $certain === 0];
	}

	// The classes of the forms containers the component trace proves attached at the clone to every object it copies, on
	// every path reaching it (added or created through a factory before it, as a child or under children), where the
	// clone is the whole expression, the assigned value or the returned value of its statement and every class the value
	// and the children between may be reaches the component model's __clone(); null otherwise. Asked for a control whose
	// factories attach no form too.

	/**
	 * @param list<string> $classes
	 * @return non-empty-list<string>|null
	 */
	private function attachedForms(Expr $node, array $classes, Scope $scope): ?array
	{
		if (!$this->copiesChildren($classes) || !$this->isWholeOperation($node, $scope)) {
			return null;
		}

		$copied = $this->keepingClones($this->clonedChildren->formsAt($node, $scope));

		return $copied === null ? null : $copied[0];
	}

	// A clone of `$this` the trace proves where the children `$this` may hold under a name are forms, which the end of the
	// run judges (ClonedChildren::deferredAt()), as the clone is the whole operation of its statement; null otherwise.

	/**
	 * @param list<string> $classes
	 * @return array{non-empty-list<non-empty-list<array{string|null, list<string>}>>|null, array<string, array{list<string>, list<string>, list<string>}>, list<string>, list<string>}|null
	 */
	private function waitingForms(Expr $node, array $classes, Scope $scope): ?array
	{
		if (!$this->copiesChildren($classes) || !$this->isWholeOperation($node, $scope)) {
			return null;
		}

		return $this->clonedChildren->deferredAt($node, $scope);
	}

	// The classes of the forms containers the construction of the value's final classes attaches to it and of the
	// children between, where every class the value and the children between may be reaches the component model's
	// __clone() (ClonedChildren); null otherwise.

	/**
	 * @param list<string> $classes
	 * @return array{non-empty-list<string>, list<string>}|null
	 */
	private function constructedForms(Expr $node, array $classes, Scope $scope): ?array
	{
		if ($classes === [] || !$this->copiesChildren($classes)) {
			return null;
		}

		return $this->keepingClones($this->clonedChildren->formsConstructed($classes, $node, $scope));
	}

	/**
	 * @param array{non-empty-list<string>, list<string>}|null $copied
	 * @return array{non-empty-list<string>, list<string>}|null
	 */
	private function keepingClones(?array $copied): ?array
	{
		if ($copied === null) {
			return null;
		}

		[$forms, $between] = $copied;
		foreach ([Container::class => $forms, ComponentContainer::class => $between] as $target => $copiedClasses) {
			foreach ($copiedClasses as $copiedClass) {
				if (
					!$this->reflectionProvider->hasClass($copiedClass)
					|| $this->reaches($this->reflectionProvider->getClass($copiedClass), $target) !== true
				) {
					return null;
				}
			}
		}

		return $copied;
	}

	// Every class the value may be is a component-model container whose __clone() reaches the component model's.

	/**
	 * @param list<string> $classes
	 */
	private function copiesChildren(array $classes): bool
	{
		if ($classes === []) {
			return false;
		}

		foreach ($classes as $class) {
			if (!$this->reflectionProvider->hasClass($class)) {
				return false;
			}

			$reflection = $this->reflectionProvider->getClass($class);
			$target = $reflection->is(Container::class) ? Container::class : ComponentContainer::class;
			if (!$reflection->is(ComponentContainer::class) || $this->reaches($reflection, $target) !== true) {
				return false;
			}
		}

		return true;
	}

	// The classes of the forms container whose monitor() callback clones the ancestor it receives, and whether that
	// ancestor is its parent: the callback runs with the forms container attached under that ancestor
	// (FormCloneVendorTest), whose clone reaches it only through children cloning theirs, so it is proven only where the
	// form is a child of `$this` read by a literal name and `$this` is of the monitored class. The clone is the first
	// parameter of the closure or arrow function handed as the attached handler, no write of it and no call before the
	// clone in the callback, the whole operation of its statement; the receiver of monitor() is typed in the callback
	// (`$this`, a child or property of it, a variable it captures by value), every class of it a forms container keeping
	// nette/forms' __clone(); null otherwise.

	/**
	 * @param list<string> $classes
	 * @return array{non-empty-list<string>, bool}|null
	 */
	private function monitoringForms(Expr $node, Expr $cloned, array $classes, Scope $scope): ?array
	{
		if (!$cloned instanceof Variable || !is_string($cloned->name) || !$this->copiesChildren($classes)) {
			return null;
		}

		$held = ReadPoint::closureHolding($this->model->fileStatements($scope), $node);
		if ($held === null) {
			return null;
		}

		[$callback, $body, $declaring] = $held;
		$param = $callback->params[0] ?? null;
		if (
			$param === null
			|| $param->byRef
			|| $param->variadic
			|| !$param->var instanceof Variable
			|| $param->var->name !== $cloned->name
		) {
			return null;
		}

		$call = Selection::callTaking($declaring, $callback);
		if (
			$call === null
			|| !$call->name instanceof Identifier
			|| $call->name->toLowerString() !== 'monitor'
			|| self::attachedHandler($call) !== $callback
			|| !self::seenInCallback($call->var, $callback)
		) {
			return null;
		}

		$first = $callback instanceof ArrowFunction
			? $callback->expr === $node
			: $this->runsFirst($node, $cloned->name, $body, $scope);
		if (!$first) {
			return null;
		}

		$receivers = $scope->getType($call->var)->getObjectClassNames();
		if ($receivers === []) {
			return null;
		}

		foreach ($receivers as $receiver) {
			if (
				!$this->reflectionProvider->hasClass($receiver)
				|| $this->reaches($this->reflectionProvider->getClass($receiver), Container::class) !== true
			) {
				return null;
			}
		}

		return [$receivers, self::monitorsParent($call, $scope)];
	}

	// monitor() is called on a child `$this` holds under a literal name, for a class `$this` is of: the closest ancestor
	// of that class is `$this`, the child's parent.
	private static function monitorsParent(MethodCall $call, Scope $scope): bool
	{
		$receiver = $call->var;
		$name = null;
		$holder = null;
		if ($receiver instanceof ArrayDimFetch) {
			$name = $receiver->dim;
			$holder = $receiver->var;
		} elseif (
			$receiver instanceof MethodCall
			&& $receiver->name instanceof Identifier
			&& $receiver->name->toLowerString() === 'getcomponent'
			&& count($receiver->getArgs()) === 1
		) {
			$name = $receiver->getArgs()[0]->value;
			$holder = $receiver->var;
		}

		$type = $call->getArgs()[0] ?? null;
		if (
			!$name instanceof String_
			|| strpos($name->value, '-') !== false
			|| !$holder instanceof Variable
			|| $holder->name !== 'this'
			|| $type === null
			|| $type->unpack
			|| $type->name !== null
			|| !$scope->isInClass()
		) {
			return false;
		}

		$monitored = $scope->getType($type->value)->getConstantStrings();

		return count($monitored) === 1 && $scope->getClassReflection()->is($monitored[0]->getValue());
	}

	// In the closure's body, the clone is the whole operation of its statement, no call runs before it, and the parameter
	// holds what the callback was handed.
	private function runsFirst(Expr $node, string $parameter, VariableEffects $body, Scope $scope): bool
	{
		$flow = $body->flow();
		$writes = $flow->reachingWrites($node, $parameter);
		if ($writes->getPartial() !== [] || $writes->getUndefined() !== Tier::NEVER) {
			return false;
		}

		foreach ($writes->getEffects() as $write) {
			if (!$write->getReason()->is(Reason::PARAMETER)) {
				return false;
			}
		}

		foreach ($body->calls() as $earlier) {
			if ($flow->ranBefore($earlier->getNode(), $node) !== Tier::NEVER) {
				return false;
			}
		}

		return $this->isWholeOperation($node, $scope);
	}

	private static function attachedHandler(MethodCall $call): ?Expr
	{
		$position = 0;
		foreach ($call->getArgs() as $arg) {
			if ($arg->unpack) {
				return null;
			}

			if ($arg->name !== null) {
				if ($arg->name->toString() === 'attached') {
					return $arg->value;
				}

				continue;
			}

			if ($position === 1) {
				return $arg->value;
			}

			$position++;
		}

		return null;
	}

	// The callback's scope types the receiver as monitor() is called on it: `$this` in a closure binding it, or a child
	// or property of it read by literal names, or a variable an arrow function captures, or a closure by value.

	/**
	 * @param Closure|ArrowFunction $callback
	 */
	private static function seenInCallback(Expr $receiver, Expr $callback): bool
	{
		while (
			($receiver instanceof ArrayDimFetch && ComponentPath::offsetName($receiver->dim) !== null)
			|| ($receiver instanceof PropertyFetch && $receiver->name instanceof Identifier)
		) {
			$receiver = $receiver->var;
		}

		if (!$receiver instanceof Variable || !is_string($receiver->name)) {
			return false;
		}

		if ($receiver->name === 'this') {
			return !$callback->static;
		}

		foreach ($callback->params as $param) {
			if ($param->var instanceof Variable && $param->var->name === $receiver->name) {
				return false;
			}
		}

		if ($callback instanceof ArrowFunction) {
			return true;
		}

		foreach ($callback->uses as $use) {
			if ($use->var->name === $receiver->name) {
				return !$use->byRef;
			}
		}

		return false;
	}

	// Nothing of the statement runs before the clone: the trace answers for the state before the statement.
	private function isWholeOperation(Expr $node, Scope $scope): bool
	{
		$structure = ReadPoint::structureAround($this->model->fileStatements($scope), $node);
		if ($structure === null) {
			return false;
		}

		$chain = $structure->chainOf($node);
		$statement = $chain === [] ? null : $chain[count($chain) - 1]->getStatement();
		if ($statement instanceof Return_) {
			return $statement->expr === $node;
		}

		if (!$statement instanceof Expression) {
			return false;
		}

		$expr = $statement->expr;
		if (
			$expr instanceof Assign
			&& (
				($expr->var instanceof Variable && is_string($expr->var->name))
				|| (
					$expr->var instanceof PropertyFetch
					&& $expr->var->var instanceof Variable
					&& $expr->var->var->name === 'this'
					&& $expr->var->name instanceof Identifier
				)
			)
		) {
			$expr = $expr->expr;
		}

		return $expr === $node;
	}

	// Whether the class's __clone() reaches the one the target class declares: true where every override on the way
	// calls its parent's, false where one does not, null where a body cannot be read.
	private function reaches(ClassReflection $class, string $target): ?bool
	{
		for ($depth = 0; $depth < 16; $depth++) {
			if (!$class->hasNativeMethod('__clone')) {
				return false;
			}

			$declaring = $class->getNativeMethod('__clone')->getDeclaringClass();
			if ($declaring->getName() === $target) {
				return true;
			}

			$method = $this->methods->methodNodeOf($declaring->getName(), '__clone');
			if ($method === null) {
				return null;
			}

			if (!self::callsParentClone($method)) {
				return false;
			}

			$parent = $declaring->getParentClass();
			if ($parent === null) {
				return false;
			}

			$class = $parent;
		}

		return null;
	}

	private static function callsParentClone(ClassMethod $method): bool
	{
		return (new NodeFinder())->findFirst(
			$method->stmts ?? [],
			static fn (Node $node): bool => $node instanceof StaticCall
				&& $node->class instanceof Name
				&& $node->class->toLowerString() === 'parent'
				&& $node->name instanceof Identifier
				&& $node->name->toLowerString() === '__clone',
		) !== null;
	}

	// A control holds a form only once something attached it: a factory of one, or a method of the class adding one; in a
	// closed project also one of a concrete scanned subclass, which a value of the class may be
	// (ClonedChildren::concreteSubclasses()).
	private function mayHoldForm(ClassReflection $class, Scope $scope): bool
	{
		if (self::declaresFormFactory($class)) {
			return true;
		}

		foreach ($this->clonedChildren->concreteSubclasses($class, $scope) as $subclass) {
			if (self::declaresFormFactory($subclass)) {
				return true;
			}
		}

		return false;
	}

	private static function declaresFormFactory(ClassReflection $class): bool
	{
		$forms = new ObjectType(Container::class);
		foreach ($class->getNativeReflection()->getMethods() as $method) {
			$name = strtolower($method->getName());
			if ($name === 'createcomponent' || strncmp($name, 'createcomponent', 15) !== 0) {
				continue;
			}

			$variants = $class->getNativeMethod($method->getName())->getVariants();
			foreach ($variants as $variant) {
				if (!$forms->isSuperTypeOf($variant->getReturnType())->no()) {
					return true;
				}
			}
		}

		return false;
	}

	// Inside a try whose catch takes the exception, in a method, a function, a closure or a file's top level (directly,
	// not from a closure the try creates).
	private function caught(Expr $node, Scope $scope): bool
	{
		$structure = ReadPoint::structureAround($this->model->fileStatements($scope), $node);
		if ($structure === null) {
			return false;
		}

		$exception = new ObjectType(NotImplementedException::class);
		foreach ($structure->chainOf($node) as $position) {
			$try = $position->getOwner();
			if (!$try instanceof TryCatch) {
				continue;
			}

			foreach ($try->catches as $catch) {
				foreach ($catch->types as $caughtType) {
					if ((new ObjectType($caughtType->toString()))->isSuperTypeOf($exception)->yes()) {
						return true;
					}
				}
			}
		}

		return false;
	}

}
