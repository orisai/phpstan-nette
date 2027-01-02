<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\NetteTracing;

use Nette\Application\LinkGenerator;
use Nette\Application\UI\Component;
use Nette\Application\UI\ComponentReflection;
use Nette\Application\UI\Control;
use Nette\Application\UI\Link;
use Nette\Application\UI\MethodReflection;
use Nette\Application\UI\Presenter;
use Nette\Application\UI\Renderable;
use Nette\Application\UI\SignalReceiver;
use Nette\Application\UI\StatePersistent;
use Nette\Application\UI\TemplateFactory as UiTemplateFactory;
use Nette\Bridges\ApplicationLatte\TemplateFactory as BridgeTemplateFactory;
use Nette\ComponentModel\Component as ModelComponent;
use Nette\ComponentModel\Container;
use Nette\ComponentModel\IComponent;
use Nette\ComponentModel\IContainer;
use OriPhpstan\Trace\Compose\Flow;
use OriPhpstan\Trace\Compose\PathState;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\BooleanOr;
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalOr;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Reflection\ClassReflection;
use ReflectionMethod;
use function in_array;
use function is_numeric;
use function is_string;
use function strtolower;

/**
 * The library's model of the nette/application calls a traced body does not enter: what changes the action or the view,
 * what ends the request, and the conditions a presenter decides on its own action and view.
 */
final class NetteModel
{

	public const VAR_ENTRY = 'entry';

	public const VAR_ACTION = 'action';

	/**
	 * The action the request names, which the `action` parameter holds: the entry action.
	 */
	public const VAR_REQUEST_ACTION = 'requestAction';

	public const VAR_VIEW = 'view';

	public const VAR_SWITCH = 'switch';

	private const DEFAULT_ACTION = 'default';

	public const VAR_SENT = 'sent';

	/**
	 * The step of the lifecycle a path is in (Lifecycle::PHASE_*).
	 */
	public const VAR_PHASE = 'phase';

	/**
	 * How a path ended the request before sending its template: with a response (RESPONDED_RESPONSE) or by leaving for
	 * another request (RESPONDED_REDIRECT), which renders nothing; the two are kept apart.
	 */
	public const VAR_RESPONDED = 'responded';

	public const RESPONDED_RESPONSE = 'response';

	public const RESPONDED_REDIRECT = 'redirect';

	/**
	 * The lifecycle step a path ended the request in with a response or a redirect, and the call ending it: paths
	 * ending in different steps or at different calls are kept apart.
	 */
	public const VAR_RESPONDED_IN = 'respondedIn';

	public const VAR_RESPONDED_AT = 'respondedAt';

	/**
	 * sendTemplate(): the response is the template, rendered once the request has been shut down.
	 */
	public const ABORT_TEMPLATE = Flow::ABORT_PREFIX . 'template';

	/**
	 * A redirect, a forward, another response or terminate(): shut down, nothing rendered.
	 */
	public const ABORT_RESPONSE = Flow::ABORT_PREFIX . 'response';

	/**
	 * switch() (3.2+): the action or render method of another action runs instead.
	 */
	public const ABORT_SWITCH = Flow::ABORT_PREFIX . 'switch';

	/**
	 * The nette/application and nette/component-model classes the model answers for, the template factory and the value
	 * objects keeping a component only to read it included: a method they declare is never followed.
	 */
	public const MODELLED_CLASSES = [
		IComponent::class,
		IContainer::class,
		ModelComponent::class,
		Container::class,
		Component::class,
		Control::class,
		Presenter::class,
		SignalReceiver::class,
		StatePersistent::class,
		Renderable::class,
		UiTemplateFactory::class,
		BridgeTemplateFactory::class,
		Link::class,
		LinkGenerator::class,
		ComponentReflection::class, // @phpstan-ignore classConstant.internalClass (the component API's own reflection)
		MethodReflection::class, // @phpstan-ignore classConstant.internalClass (the component API's own reflection)
	];

	private const RESPONSES = [
		Component::class => ['redirect', 'redirectpermanent'],
		// detectedCsrf() is redirect('this'), or error() when no link can be made.
		Presenter::class => ['redirecturl', 'forward', 'sendresponse', 'sendjson', 'sendpayload', 'terminate', 'detectedcsrf'],
	];

	private const SENDS = ['sendresponse', 'sendjson', 'sendpayload'];

	private const MAY_RESPOND = ['canonicalize', 'lastmodified', 'restorerequest'];

	/** @var array<string, true> */
	private array $earlyTerminating = [];

	/** @var array<string, list<string>> */
	private array $earlyTerminatingByMethod = [];

	/**
	 * PHPStan's earlyTerminatingMethodCalls: methods of a class (and of its descendants, as PHPStan reads them) that
	 * never return.
	 *
	 * @param array<string, list<string>> $earlyTerminatingMethodCalls
	 */
	public function __construct(array $earlyTerminatingMethodCalls = [])
	{
		foreach ($earlyTerminatingMethodCalls as $class => $methods) {
			foreach ($methods as $method) {
				$this->earlyTerminating[strtolower($class) . '::' . strtolower($method)] = true;
				$this->earlyTerminatingByMethod[strtolower($method)][] = $class;
			}
		}
	}

	public function models(ReflectionMethod $target): bool
	{
		$class = $target->getDeclaringClass()->getName();

		return in_array($class, self::MODELLED_CLASSES, true);
	}

	/**
	 * A response a presenter sends is sent once the request ends (`Application::run()`): its send() runs.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return list<array{Expr, string}>
	 */
	public function callsBack(ReflectionMethod $target, $call): array
	{
		$response = $call->isPartialFunctionApplication() ? null : ($call->getArgs()[0]->value ?? null);

		return $response !== null
			&& $target->getDeclaringClass()->getName() === Presenter::class
			&& strtolower($target->getName()) === 'sendresponse'
			? [[$response, 'send']]
			: [];
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{0: string, 1: PathState, 2?: PathState}|null
	 */
	public function boundaryCall(ReflectionMethod $target, $call, PathState $state): ?array
	{
		$class = $target->getDeclaringClass()->getName();
		$method = strtolower($target->getName());

		if ($class === Presenter::class) {
			if ($method === 'setview') {
				return [Flow::NEXT, $state->withVar(self::VAR_VIEW, self::literalArgument($call))];
			}

			if ($method === 'changeaction') {
				$action = self::literalArgument($call);

				return [Flow::NEXT, $state->withVar(self::VAR_ACTION, $action)->withVar(self::VAR_VIEW, $action)];
			}

			if ($method === 'switch') {
				return [self::ABORT_SWITCH, $state->withVar(self::VAR_SWITCH, self::literalArgument($call) ?? '')];
			}

			// A response these may send, or not: canonicalize() redirects to the canonical URL, lastModified() ends a
			// conditional request with terminate(), restoreRequest() forwards or redirects to a stored request.
			if (in_array($method, self::MAY_RESPOND, true)) {
				return [
					self::ABORT_RESPONSE,
					self::responded($state, self::RESPONDED_REDIRECT, $method, $call),
					$state,
				];
			}

			if ($method === 'sendtemplate') {
				return $call->args === []
					? [self::ABORT_TEMPLATE, $state]
					: [self::ABORT_RESPONSE, self::responded($state, self::RESPONDED_RESPONSE, $method, $call)];
			}
		}

		if (in_array($method, self::RESPONSES[$class] ?? [], true)) {
			return [
				self::ABORT_RESPONSE,
				self::responded(
					$state,
					in_array($method, self::SENDS, true) ? self::RESPONDED_RESPONSE : self::RESPONDED_REDIRECT,
					$method,
					$call,
				),
			];
		}

		if (
			(
				$class === Component::class
				&& $method === 'error'
			)
			|| isset($this->earlyTerminating[strtolower(
				$class,
			) . '::' . $method])
		) {
			return [Flow::THROW, $state];
		}

		return null;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private static function responded(PathState $state, string $kind, string $method, $call): PathState
	{
		return $state
			->withVar(self::VAR_RESPONDED, $kind)
			->withVar(self::VAR_RESPONDED_AT, $method . ':' . $call->getStartLine());
	}

	public function mayTerminate(string $methodName): bool
	{
		return isset($this->earlyTerminatingByMethod[strtolower($methodName)]);
	}

	/**
	 * A method PHPStan's earlyTerminatingMethodCalls lists for the receiver's class: PHPStan applies an entry to the
	 * class it names and to its descendants.
	 */
	public function terminates(ClassReflection $receiver, ReflectionMethod $target): bool
	{
		foreach ($this->earlyTerminatingByMethod[strtolower($target->getName())] ?? [] as $class) {
			if ($receiver->is($class)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param (callable(Expr): (bool|null))|null $other decides a part of the condition this model does not
	 */
	public function condition(Expr $condition, PathState $state, ?callable $other = null): ?bool
	{
		if ($condition instanceof BooleanNot) {
			$inner = $this->condition($condition->expr, $state, $other);

			return $inner === null ? null : !$inner;
		}

		if ($condition instanceof BooleanAnd || $condition instanceof LogicalAnd) {
			$left = $this->condition($condition->left, $state, $other);
			$right = $this->condition($condition->right, $state, $other);
			if ($left === false || $right === false) {
				return false;
			}

			return $left === true && $right === true ? true : null;
		}

		if ($condition instanceof BooleanOr || $condition instanceof LogicalOr) {
			$left = $this->condition($condition->left, $state, $other);
			$right = $this->condition($condition->right, $state, $other);
			if ($left === true || $right === true) {
				return true;
			}

			return $left === false && $right === false ? false : null;
		}

		if ($condition instanceof ConstFetch) {
			$name = strtolower($condition->name->toString());

			return $name === 'true' ? true : ($name === 'false' ? false : null);
		}

		if (
			$condition instanceof Identical
			|| $condition instanceof Equal
			|| $condition instanceof NotIdentical
			|| $condition instanceof NotEqual
		) {
			$equal = $this->comparison($condition->left, $condition->right, $state)
				?? $this->comparison($condition->right, $condition->left, $state);
			if ($equal === null) {
				return null;
			}

			return $condition instanceof Identical || $condition instanceof Equal ? $equal : !$equal;
		}

		if (
			$condition instanceof FuncCall
			&& $condition->name instanceof Name
			&& strtolower($condition->name->toString()) === 'in_array'
		) {
			return $this->membership($condition, $state);
		}

		return $other === null ? null : $other($condition);
	}

	private function comparison(Expr $subject, Expr $literal, PathState $state): ?bool
	{
		if (!$literal instanceof String_) {
			return null;
		}

		if (self::readsActionParameter($subject)) {
			return self::requestActionIs($literal->value, $state);
		}

		$value = $this->lifecycleValue($subject, $state);

		return $value === null ? null : $value === $literal->value;
	}

	private function membership(FuncCall $call, PathState $state): ?bool
	{
		$needle = $call->args[0] ?? null;
		$haystack = $call->args[1] ?? null;
		if (!$needle instanceof Arg || !$haystack instanceof Arg || !$haystack->value instanceof Array_) {
			return null;
		}

		$parameter = self::readsActionParameter($needle->value);
		$value = $parameter ? null : $this->lifecycleValue($needle->value, $state);
		if (!$parameter && $value === null) {
			return null;
		}

		$found = false;
		foreach ($haystack->value->items as $item) {
			if (!$item->value instanceof String_ || $item->key !== null || $item->unpack) {
				return null;
			}

			$is = $parameter ? self::requestActionIs($item->value->value, $state) : $item->value->value === $value;
			if ($is === true) {
				return true;
			}

			$found = $is === null ? null : $found;
		}

		return $found;
	}

	/**
	 * Whether the `action` parameter of the request is the value, compared loosely too: the entry action, or no value
	 * where the entry action is the default one, which Nette reads from a missing key.
	 */
	private static function requestActionIs(string $value, PathState $state): ?bool
	{
		$action = $state->hasVar(self::VAR_REQUEST_ACTION) ? $state->getVar(self::VAR_REQUEST_ACTION) : null;
		if (!is_string($action) || $action === Lifecycle::UNKNOWN_ACTION) {
			return null;
		}

		if ($value === $action) {
			return $action === self::DEFAULT_ACTION ? null : true;
		}

		if ($action === self::DEFAULT_ACTION && in_array($value, ['', '0'], true)) {
			return null;
		}

		return is_numeric($value) && is_numeric($action) ? null : false;
	}

	/**
	 * The state after a statement: one that may write the `action` parameter of `$this` leaves it unknown.
	 */
	public static function afterStatement(Stmt $stmt, PathState $state): PathState
	{
		$targets = [];
		if ($stmt instanceof Expression) {
			for (
				$expr = $stmt->expr;
				$expr instanceof Assign || $expr instanceof AssignOp || $expr instanceof AssignRef;
				$expr = $expr->expr
			) {
				$targets[] = $expr->var;
			}
		} elseif ($stmt instanceof Unset_) {
			$targets = $stmt->vars;
		}

		foreach ($targets as $target) {
			$key = null;
			while ($target instanceof ArrayDimFetch) {
				$key = $target->dim;
				$target = $target->var;
			}

			if (self::isParameters($target) && (!$key instanceof String_ || self::isActionKey($key))) {
				return $state->withVar(self::VAR_REQUEST_ACTION, null);
			}
		}

		return $state;
	}

	private static function isParameters(Expr $expression): bool
	{
		return $expression instanceof PropertyFetch
			&& self::isThis($expression->var)
			&& $expression->name instanceof Identifier
			&& $expression->name->toString() === 'params';
	}

	/**
	 * Whether an expression reads the `action` parameter of `$this`: `getParameter()`, an offset of `getParameters()`
	 * or of `$this->params`.
	 */
	private static function readsActionParameter(Expr $expression): bool
	{
		if (
			$expression instanceof MethodCall
			&& $expression->name instanceof Identifier
			&& $expression->name->toLowerString() === 'getparameter'
			&& !$expression->isPartialFunctionApplication()
		) {
			$key = $expression->getArgs()[0]->value ?? null;

			return self::isThis($expression->var) && self::isActionKey($key);
		}

		if (!$expression instanceof ArrayDimFetch || !self::isActionKey($expression->dim)) {
			return false;
		}

		$parameters = $expression->var;

		return self::isParameters($parameters)
			|| $parameters instanceof MethodCall
			&& $parameters->name instanceof Identifier
			&& $parameters->name->toLowerString() === 'getparameters'
			&& self::isThis($parameters->var);
	}

	private static function isThis(Expr $expression): bool
	{
		return $expression instanceof Variable && $expression->name === 'this';
	}

	private static function isActionKey(?Expr $key): bool
	{
		return ($key instanceof String_ && $key->value === 'action')
			|| (
				$key instanceof ClassConstFetch
				&& $key->name instanceof Identifier
				&& in_array($key->name->toString(), ['ActionKey', 'ACTION_KEY'], true)
			);
	}

	/**
	 * The current action or view a presenter path is known to have; null for anything else.
	 */
	private function lifecycleValue(Expr $expr, PathState $state): ?string
	{
		if (!$state->hasVar(self::VAR_ACTION)) {
			return null;
		}

		$name = null;
		if (
			$expr instanceof PropertyFetch
			&& $expr->var instanceof Variable
			&& $expr->var->name === 'this'
			&& $expr->name instanceof Identifier
		) {
			$name = $expr->name->toString();
		} elseif (
			$expr instanceof MethodCall
			&& $expr->var instanceof Variable
			&& $expr->var->name === 'this'
			&& $expr->name instanceof Identifier
			&& $expr->args === []
		) {
			$name = ['getaction' => 'action', 'getview' => 'view'][strtolower($expr->name->toString())] ?? null;
		}

		$value = $name === 'action'
			? $state->getVar(self::VAR_ACTION)
			: ($name === 'view' ? $state->getVar(self::VAR_VIEW) : null);

		return $value === Lifecycle::UNKNOWN_ACTION ? null : $value;
	}

	/**
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 */
	private static function literalArgument($call): ?string
	{
		$first = $call->args[0] ?? null;

		return $first instanceof Arg && $first->value instanceof String_ ? $first->value->value : null;
	}

}
