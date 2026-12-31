<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Index;

use OriPhpstan\Nette\Component\Access\FileBindings;
use OriPhpstan\Nette\Component\Access\WrittenNames;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Forms\Graph\FunctionNodes;
use OriPhpstan\Nette\Forms\Graph\RegisteringMethodName;
use OriPhpstan\Nette\Support\DeclaredNames;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use function array_keys;
use function array_merge;
use function array_values;
use function count;
use function implode;
use function in_array;
use function is_string;
use function spl_object_id;
use function strtolower;
use function substr;

final class RegistrationRecognizer
{

	public const BUTTON_EVENT = 'onClick';

	private ?FunctionLike $nodesFunction = null;

	private ?FunctionNodes $nodes = null;

	private ?FileBindings $names = null;

	/**
	 * The variable an event receiver hangs off through `add*` calls, literal offsets, literal getComponent() hops and
	 * locals bound once to such a chain; a variable in $stopAt is a root.
	 *
	 * @param array<string, true> $stopAt
	 */
	public function eventReceiverRoot(Expr $expr, ClassMethod $method, array $stopAt): ?string
	{
		$nodes = $this->nodesOf($method);
		$closureInnerIds = $nodes->innerIds;
		$seen = [];
		while (true) {
			if ($expr instanceof Variable) {
				if (!is_string($expr->name) || $expr->name === 'this' || isset($seen[$expr->name])) {
					return null;
				}

				$name = $expr->name;
				if (isset($stopAt[$name])) {
					return $name;
				}

				$seen[$name] = true;
				$assigns = [];
				foreach ($nodes->assigns as $assign) {
					if ($assign->var instanceof Variable && $assign->var->name === $name) {
						$assigns[] = $assign;
					}
				}

				if (count($assigns) !== 1 || isset($closureInnerIds[spl_object_id($assigns[0])])) {
					return null;
				}

				$bound = $assigns[0]->expr;
				if (!$bound instanceof MethodCall && !$bound instanceof ArrayDimFetch) {
					return $name;
				}

				$expr = $bound;

				continue;
			}

			if ($expr instanceof ArrayDimFetch && ComponentPath::offsetName($expr->dim) !== null) {
				$expr = $expr->var;

				continue;
			}

			if (
				$expr instanceof MethodCall
				&& $expr->name instanceof Identifier
				&& !$expr->isPartialFunctionApplication()
				&& (
					RegisteringMethodName::matches($expr->name->toString())
					|| $this->literalAccess($expr) !== null
				)
			) {
				$expr = $expr->var;

				continue;
			}

			return null;
		}
	}

	/**
	 * Component-tree mutations reached through a component access rather than the builder (closure bodies included),
	 * through local copies, hand-overs and getter hops too.
	 *
	 * @param array<string, true> $selfDispatchProperties property names of the enclosing class, which
	 *                                                    `$this->name(...)` invokes as a callable
	 * @return list<RegistrationFact>
	 */
	public function componentMutations(ClassMethod $method, string $className, array $selfDispatchProperties): array
	{
		$nodes = $this->nodesOf($method);
		$methodName = $method->name->toString();

		$aliases = $this->localAliases($nodes);

		$facts = [];
		foreach ($nodes->assigns as $assign) {
			// An offset write mutates the component the last-but-one offset names.
			if (!$assign->var instanceof ArrayDimFetch || self::isNeverComponent($assign->expr)) {
				continue;
			}

			$target = $this->componentAccessChain($assign->var->var);
			if ($target !== null) {
				$facts[] = $this->mutationFact($className, $target, null, $methodName, RegistrationFact::VIA_DIRECT);
			}
		}

		foreach ($nodes->methodCalls as $call) {
			if (!$call->name instanceof Identifier || $call->isPartialFunctionApplication()) {
				continue;
			}

			$name = $call->name->toString();

			// setParent's receiver is the child; the mutated component is the parent its first argument names.
			if ($name === 'setParent') {
				$args = $call->getArgs();
				$parent = isset($args[0]) ? $this->componentAccessChain($args[0]->value) : null;
				if ($parent !== null) {
					$facts[] = $this->mutationFact($className, $parent, null, $methodName);
				}

				continue;
			}

			if (strtolower($name) === 'setitems') {
				foreach ($this->itemsHolders($call->var, $aliases) as $holder) {
					$facts[] = $this->mutationFact(
						$className,
						$holder,
						null,
						$methodName,
						RegistrationFact::VIA_ITEMS,
					);
				}

				continue;
			}

			if (!self::isMutatingMethod($name)) {
				continue;
			}

			$receiver = $this->componentAccessChain($call->var);
			if ($receiver !== null) {
				$facts[] = $this->mutationFact($className, $receiver, null, $methodName, RegistrationFact::VIA_DIRECT);

				continue;
			}

			if ($call->var instanceof Variable && is_string($call->var->name)) {
				foreach ($aliases[$call->var->name] ?? [] as $aliased) {
					$facts[] = $this->mutationFact($className, $aliased, null, $methodName);
				}

				continue;
			}

			$indirect = $this->indirectAccessRoot($call->var);
			if ($indirect !== null) {
				$facts[] = $this->mutationFact($className, $indirect, null, $methodName);
			}
		}

		$known = [];
		foreach ($facts as $fact) {
			$known[$fact->getOwnerScope() . "\0" . $fact->getMutatedComponent()] = !$fact->isItemsMutation();
		}

		foreach ($this->handedOverAccesses($nodes, $selfDispatchProperties) as $handOver) {
			$facts[] = $this->mutationFact($className, $handOver['access'], $handOver['callee'], $methodName);
		}

		$bindings = self::bindings($nodes);
		foreach ($this->addedTo($nodes, $selfDispatchProperties) as [$expr, $via, $callee, $handedOver]) {
			foreach ($this->reached($expr, $bindings) as [$root, $path]) {
				if ($root === null && $handedOver) {
					continue;
				}

				if ($root !== null && $root !== '') {
					$facts[] = RegistrationFact::componentMutation(
						$className,
						RegistrationFact::OWNER_UNKNOWN,
						'',
						'',
						$callee,
						$methodName,
						$via,
						$path,
						[],
						$root,
					);

					continue;
				}

				foreach (RegistrationFact::componentMutationsAlong(
					$className,
					$root === '',
					$path,
					$callee,
					$methodName,
					$via,
				) as $fact) {
					// The component itself is named by the facts above wherever they read the access.
					$isNew = $fact->getOwnerScope() === RegistrationFact::OWNER_SELF
						&& !($known[$fact->getOwnerScope() . "\0" . $fact->getMutatedComponent()] ?? false);
					if ($fact->getBelow() !== [] || (!$handedOver && $isNew)) {
						$facts[] = $fact;
					}
				}
			}
		}

		return $facts;
	}

	/**
	 * The components the method returns, by their paths from `$this` or from what another method of it returns.
	 *
	 * @return list<RegistrationFact>
	 */
	public function componentGetters(ClassMethod $method, string $className): array
	{
		$nodes = $this->nodesOf($method);
		$bindings = null;
		$facts = [];
		foreach ($nodes->returns as $return) {
			if ($return->expr === null || isset($nodes->innerIds[spl_object_id($return)])) {
				continue;
			}

			$bindings ??= self::bindings($nodes);
			foreach ($this->reached($return->expr, $bindings) as [$root, $path]) {
				if ($root !== null && ($root !== '' || $path !== [])) {
					$facts[] = RegistrationFact::componentGetter(
						$className,
						$method->name->toString(),
						$root === '' ? null : $root,
						$path,
					);
				}
			}
		}

		return $facts;
	}

	/**
	 * The expressions whose component the function adds to or hands over, with the via of the site, the callee a
	 * hand-over depends on and whether it is one.
	 *
	 * @param array<string, true> $selfDispatchProperties
	 * @return list<array{Expr, RegistrationFact::VIA_*, string|null, bool}>
	 */
	private function addedTo(FunctionNodes $nodes, array $selfDispatchProperties): array
	{
		$added = [];
		foreach ($nodes->assigns as $assign) {
			if ($assign->var instanceof ArrayDimFetch && !self::isNeverComponent($assign->expr)) {
				$added[] = [$assign->var->var, RegistrationFact::VIA_INDIRECT, null, false];
			}
		}

		foreach ($nodes->callLikes as $call) {
			if ($call->isPartialFunctionApplication()) {
				continue;
			}

			if ($call instanceof MethodCall && $call->name instanceof Identifier) {
				$name = $call->name->toString();
				$args = $call->getArgs();
				if ($name === 'setParent' && isset($args[0])) {
					$added[] = [$args[0]->value, RegistrationFact::VIA_INDIRECT, null, false];

					continue;
				}

				if (self::isMutatingMethod($name)) {
					$added[] = [$call->var, RegistrationFact::VIA_DIRECT, null, false];
				}
			}

			$callee = $this->isSelfPropertyDispatch($call, $selfDispatchProperties) ? null : self::calleeKeyOf($call);
			foreach ($call->getArgs() as $argIdx => $arg) {
				foreach (self::argumentComponentExprs($arg->value) as $expr) {
					$added[] = [
						$expr,
						RegistrationFact::VIA_INDIRECT,
						$callee === null ? null : RegistrationFact::calleeKey($callee, (int) $argIdx),
						true,
					];
				}
			}
		}

		return $added;
	}

	/**
	 * What each variable is bound to, an element of the expression for a foreach.
	 *
	 * @return array<string, list<array{Expr, bool}>>
	 */
	private static function bindings(FunctionNodes $nodes): array
	{
		$bindings = [];
		foreach ($nodes->assignsAndForeaches as $node) {
			$variable = $node instanceof Foreach_ ? $node->valueVar : $node->var;
			if ($variable instanceof Variable && is_string($variable->name)) {
				$bindings[$variable->name][] = [$node->expr, $node instanceof Foreach_];
			}
		}

		return $bindings;
	}

	/**
	 * The components an expression may be, by their paths from `$this` (an empty root), from what a method of `$this`
	 * returns (its name) or from an object syntax does not name (null).
	 *
	 * @param array<string, list<array{Expr, bool}>> $bindings
	 * @return list<array{string|null, list<string>}>
	 */
	private function reached(Expr $expr, array $bindings): array
	{
		if ($expr instanceof Variable) {
			if ($expr->name === 'this') {
				return [['', []]];
			}

			if (!is_string($expr->name) || !isset($bindings[$expr->name])) {
				return [[null, []]];
			}

			$bound = $bindings[$expr->name];
			$bindings[$expr->name] = [];
			$reached = [];
			foreach ($bound as [$value, $isElement]) {
				if ($isElement && $value instanceof Array_) {
					foreach ($value->items as $item) {
						$reached[] = $this->reached($item->value, $bindings);
					}
				} else {
					$reached[] = self::stepped(
						$this->reached($value, $bindings),
						$isElement ? [RegistrationFact::STEP_CHILD] : [],
					);
				}
			}

			return self::distinct(array_merge([], ...$reached));
		}

		if ($expr instanceof ArrayDimFetch) {
			return $this->below($this->reached($expr->var, $bindings), $expr->dim);
		}

		if ($expr instanceof Assign) {
			return $this->reached($expr->expr, $bindings);
		}

		if ($expr instanceof Ternary || $expr instanceof Coalesce) {
			$left = $expr instanceof Coalesce ? $expr->left : ($expr->if ?? $expr->cond);

			return self::distinct(array_merge(
				$this->reached($left, $bindings),
				$this->reached($expr instanceof Coalesce ? $expr->right : $expr->else, $bindings),
			));
		}

		if (
			(!$expr instanceof MethodCall && !$expr instanceof NullsafeMethodCall)
			|| !$expr->name instanceof Identifier
			|| $expr->isPartialFunctionApplication()
		) {
			return [];
		}

		$method = $expr->name->toString();
		// What an add returns is a new component, and a prototype is an element of HTML.
		if (self::isMutatingMethod($method) || substr($method, -9) === 'Prototype') {
			return [];
		}

		if (strtolower($method) === 'getcomponent' || strtolower($method) === 'offsetget') {
			$args = $expr->getArgs();

			return $this->below($this->reached($expr->var, $bindings), $args[0]->value ?? null);
		}

		if ($this->isThis($expr->var) && strtolower($method) !== 'getcomponents') {
			return [[$method, []]];
		}

		return self::stepped(
			$this->reached($expr->var, $bindings),
			[in_array(strtolower($method), ['getcomponents', 'getcontainers'], true)
				? RegistrationFact::STEP_ANY
				: RegistrationFact::STEP_RETURNED],
		);
	}

	/**
	 * The children of a name, for one that is no literal those of every name written for it, which no trace reads but
	 * for a class constant.
	 *
	 * @param list<array{string|null, list<string>}> $reached
	 * @return list<array{string|null, list<string>}>
	 */
	private function below(array $reached, ?Expr $name): array
	{
		$literal = ComponentPath::offsetName($name);
		if ($literal !== null) {
			return self::stepped($reached, self::stepsOf($literal));
		}

		$below = [];
		foreach ($reached as [$root, $path]) {
			$names = $root === '' && $this->nodesFunction !== null
				? WrittenNames::of($name, $this->names ??= new FileBindings([$this->nodesFunction]))
				: null;
			foreach ($names ?? [] as $one) {
				$steps = WrittenNames::isConstant($one) ? [$one] : self::stepsOf($one);
				$below[] = [
					$root,
					$name instanceof ClassConstFetch
						? [...$path, ...$steps]
						: [...$path, ...$steps, RegistrationFact::STEP_JOINED],
				];
			}

			if ($names === null) {
				$below[] = [$root, [...$path, RegistrationFact::STEP_CHILD]];
			}
		}

		return self::distinct($below);
	}

	/**
	 * @return list<string>
	 */
	private static function stepsOf(string $name): array
	{
		$names = ComponentPath::split($name);

		return count($names) === 1 ? $names : [...$names, RegistrationFact::STEP_JOINED];
	}

	/**
	 * @param list<array{string|null, list<string>}> $reached
	 * @param list<string> $steps
	 * @return list<array{string|null, list<string>}>
	 */
	private static function stepped(array $reached, array $steps): array
	{
		foreach ($reached as $i => [$root, $path]) {
			$reached[$i] = [$root, array_merge($path, $steps)];
		}

		return $reached;
	}

	/**
	 * @param list<array{string|null, list<string>}> $reached
	 * @return list<array{string|null, list<string>}>
	 */
	private static function distinct(array $reached): array
	{
		$distinct = [];
		foreach ($reached as [$root, $path]) {
			$distinct[($root ?? '-') . "\0" . implode("\0", $path)] = [$root, $path];
		}

		return array_values($distinct);
	}

	/**
	 * The components of `$this` a control with new items is read through, by literal names.
	 *
	 * @param array<string, array<string, array{scope: string, owner: string, name: string}>> $aliases
	 * @return list<array{scope: string, owner: string, name: string}>
	 */
	private function itemsHolders(Expr $control, array $aliases): array
	{
		$holders = [];
		$access = $this->literalAccess($control);
		while ($access !== null) {
			$holder = $access['receiver'];
			if ($holder instanceof Variable && is_string($holder->name)) {
				foreach ($aliases[$holder->name] ?? [] as $aliased) {
					$holders[] = $aliased;
				}

				break;
			}

			$chain = $this->componentAccessChain($holder);
			if ($chain !== null) {
				$holders[] = $chain;
			}

			$access = $this->literalAccess($holder);
		}

		$known = [];
		foreach ($holders as $holder) {
			if ($holder['scope'] !== RegistrationFact::OWNER_UNKNOWN) {
				$known[] = $holder;
			}
		}

		return $known;
	}

	/**
	 * What a method does to the components it is given: mutates a parameter itself, or hands one on to a further callee.
	 *
	 * @return list<RegistrationFact>
	 */
	public function paramMutations(ClassMethod $method, string $className): array
	{
		$methodName = $method->name->toString();

		$facts = [];
		foreach ($this->paramMutationSites($method) as [$idx, $callee]) {
			$facts[] = RegistrationFact::paramMutation($className, $methodName, $idx, $callee);
		}

		return $facts;
	}

	/**
	 * paramMutations() of a free function, recorded under both its short and its namespaced name, either of which a
	 * call site may spell.
	 *
	 * @return list<RegistrationFact>
	 */
	public function freeFunctionParamMutations(Function_ $function): array
	{
		$names = [$function->name->toString()];
		$namespaced = DeclaredNames::ofFunction($function);
		if ($namespaced !== $names[0]) {
			$names[] = $namespaced;
		}

		$facts = [];
		foreach ($this->paramMutationSites($function) as [$idx, $callee]) {
			foreach ($names as $name) {
				$facts[] = RegistrationFact::paramMutation('', $name, $idx, $callee);
			}
		}

		return $facts;
	}

	/**
	 * @return list<array{int, string|null}> parameter index and the callee key it was handed on to
	 */
	private function paramMutationSites(FunctionLike $function): array
	{
		$components = [];
		$arrays = [];
		foreach ($function->getParams() as $idx => $param) {
			if (!$param->var instanceof Variable || !is_string($param->var->name)) {
				continue; // @codeCoverageIgnore a parameter PHP parses is a named variable
			}

			if (self::mayBeComponentParam($param)) {
				$components[$param->var->name] = (int) $idx;
			}

			if (self::mayBeComponentArrayParam($param)) {
				$arrays[$param->var->name] = (int) $idx;
			}
		}

		if ($components === [] && $arrays === []) {
			return [];
		}

		$nodes = $this->nodesOf($function);
		$bindings = $this->paramBindings($nodes, $components, $arrays);

		$sites = [];
		foreach ($nodes->assigns as $assign) {
			if (!$assign->var instanceof ArrayDimFetch || self::isNeverComponent($assign->expr)) {
				continue;
			}

			foreach ($this->boundParamIndexes($assign->var->var, $bindings, $arrays) as $idx) {
				$sites[] = [$idx, null];
			}
		}

		foreach ($nodes->methodCalls as $call) {
			if (!$call->name instanceof Identifier || $call->isPartialFunctionApplication()) {
				continue;
			}

			$name = $call->name->toString();
			if ($name === 'setParent') {
				$args = $call->getArgs();
				$target = isset($args[0]) ? $this->boundParamIndexes($args[0]->value, $bindings, $arrays) : [];
				foreach ($target as $idx) {
					$sites[] = [$idx, null];
				}

				continue;
			}

			if (!self::isMutatingMethod($name)) {
				continue;
			}

			foreach ($this->boundParamIndexes($call->var, $bindings, $arrays) as $idx) {
				$sites[] = [$idx, null];
			}
		}

		foreach ($nodes->callLikes as $call) {
			if ($call->isPartialFunctionApplication()) {
				continue;
			}

			$callee = self::calleeKeyOf($call);
			foreach ($call->getArgs() as $argIdx => $arg) {
				foreach (self::argumentComponentExprs($arg->value) as $expr) {
					foreach ($this->boundParamIndexes($expr, $bindings, $arrays) as $idx) {
						$sites[] = [
							$idx,
							$callee === null ? null : RegistrationFact::calleeKey($callee, (int) $argIdx),
						];
					}
				}
			}
		}

		return $sites;
	}

	/**
	 * The variables that may hold a component the function was given: the component parameters, their local copies
	 * (closed transitively) and every variable bound to an element of an array parameter.
	 *
	 * @param array<string, int> $components
	 * @param array<string, int> $arrays
	 * @return array<string, array<int, true>>
	 */
	private function paramBindings(FunctionNodes $nodes, array $components, array $arrays): array
	{
		$bindings = [];
		foreach ($components as $name => $idx) {
			$bindings[$name][$idx] = true;
		}

		$copies = [];
		foreach ($nodes->assignsAndForeaches as $node) {
			if ($node instanceof Foreach_) {
				if ($node->valueVar instanceof Variable && is_string($node->valueVar->name)) {
					foreach ($this->arrayIndexesOf($node->expr, $arrays) as $idx) {
						$bindings[$node->valueVar->name][$idx] = true;
					}
				}

				continue;
			}

			if (!$node->var instanceof Variable || !is_string($node->var->name)) {
				continue;
			}

			if ($node->expr instanceof Variable && is_string($node->expr->name)) {
				$copies[$node->var->name][] = $node->expr->name;

				continue;
			}

			if ($node->expr instanceof ArrayDimFetch) {
				foreach ($this->arrayIndexesOf($node->expr->var, $arrays) as $idx) {
					$bindings[$node->var->name][$idx] = true;
				}
			}
		}

		for ($round = count($copies); $round > 0; $round--) {
			$changed = false;
			foreach ($copies as $target => $sources) {
				foreach ($sources as $source) {
					foreach ($bindings[$source] ?? [] as $idx => $bound) {
						if (!isset($bindings[$target][$idx])) {
							$bindings[$target][$idx] = true;
							$changed = true;
						}
					}
				}
			}

			if (!$changed) {
				break;
			}
		}

		return $bindings;
	}

	/**
	 * @param array<string, array<int, true>> $bindings
	 * @param array<string, int> $arrays
	 * @return list<int>
	 */
	private function boundParamIndexes(Expr $expr, array $bindings, array $arrays): array
	{
		if ($expr instanceof ArrayDimFetch) {
			return $this->arrayIndexesOf($expr->var, $arrays);
		}

		if (!$expr instanceof Variable || !is_string($expr->name)) {
			return [];
		}

		return array_keys($bindings[$expr->name] ?? []);
	}

	/**
	 * @param array<string, int> $arrays
	 * @return list<int>
	 */
	private function arrayIndexesOf(Expr $expr, array $arrays): array
	{
		if (!$expr instanceof Variable || !is_string($expr->name) || !isset($arrays[$expr->name])) {
			return [];
		}

		return [$arrays[$expr->name]];
	}

	/**
	 * Local variables bound to a component access, through copies transitively; a variable bound several times keeps
	 * every access (the fold is flow-insensitive).
	 *
	 * @return array<string, array<string, array{scope: string, owner: string, name: string}>>
	 */
	private function localAliases(FunctionNodes $nodes): array
	{
		$aliases = [];
		$copies = [];
		foreach ($nodes->assigns as $assign) {
			if (!$assign->var instanceof Variable || !is_string($assign->var->name)) {
				continue;
			}

			$aliased = $this->componentAccessChain($assign->expr);
			if ($aliased !== null) {
				$aliases[$assign->var->name][self::accessKey($aliased)] = $aliased;

				continue;
			}

			if ($assign->expr instanceof Variable && is_string($assign->expr->name)) {
				$copies[$assign->var->name][] = $assign->expr->name;
			}
		}

		for ($round = count($copies); $round > 0; $round--) {
			$changed = false;
			foreach ($copies as $target => $sources) {
				foreach ($sources as $source) {
					foreach ($aliases[$source] ?? [] as $key => $access) {
						if (!isset($aliases[$target][$key])) {
							$aliases[$target][$key] = $access;
							$changed = true;
						}
					}
				}
			}

			if (!$changed) {
				break;
			}
		}

		return $aliases;
	}

	/**
	 * `$this`-rooted component accesses passed as an argument, each conditional on the callee key, or unconditional
	 * when the callee cannot be named or is a property invoked as a method.
	 *
	 * @param array<string, true> $selfDispatchProperties
	 * @return list<array{access: array{scope: string, owner: string, name: string}, callee: string|null}>
	 */
	private function handedOverAccesses(FunctionNodes $nodes, array $selfDispatchProperties): array
	{
		$handOvers = [];
		foreach ($nodes->callLikes as $call) {
			if ($call->isPartialFunctionApplication()) {
				continue;
			}

			$callee = $this->isSelfPropertyDispatch($call, $selfDispatchProperties)
				? null
				: self::calleeKeyOf($call);

			foreach ($call->getArgs() as $argIdx => $arg) {
				foreach (self::argumentComponentExprs($arg->value) as $expr) {
					$access = $this->componentAccessChain($expr);
					if ($access === null || $access['scope'] === RegistrationFact::OWNER_UNKNOWN) {
						continue;
					}

					$handOvers[] = [
						'access' => $access,
						'callee' => $callee === null ? null : RegistrationFact::calleeKey($callee, (int) $argIdx),
					];
				}
			}
		}

		return $handOvers;
	}

	/**
	 * The expressions an argument may hand a component over as: the argument itself and each element of a literal
	 * array argument.
	 *
	 * @return list<Expr>
	 */
	private static function argumentComponentExprs(Expr $value): array
	{
		if (!$value instanceof Array_) {
			return [$value];
		}

		$exprs = [];
		foreach ($value->items as $item) {
			$exprs[] = $item->value;
		}

		return $exprs;
	}

	/**
	 * @param array<string, true> $selfDispatchProperties
	 */
	private function isSelfPropertyDispatch(CallLike $call, array $selfDispatchProperties): bool
	{
		return $call instanceof MethodCall
			&& $this->isThis($call->var)
			&& $call->name instanceof Identifier
			&& isset($selfDispatchProperties[$call->name->toString()]);
	}

	/**
	 * Whether the parameter is not declared as a scalar, array or callable, so it may hold a component.
	 */
	private static function mayBeComponentParam(Param $param): bool
	{
		$type = $param->type;
		if ($type instanceof NullableType) {
			$type = $type->type;
		}

		return !$type instanceof Identifier || in_array($type->toString(), ['object', 'self', 'static', 'mixed'], true);
	}

	/**
	 * Whether the parameter is undeclared or array-declared, so its elements may hold a component.
	 */
	private static function mayBeComponentArrayParam(Param $param): bool
	{
		$type = $param->type;
		if ($type instanceof NullableType) {
			$type = $type->type;
		}

		if ($type === null) {
			return true;
		}

		return $type instanceof Identifier && in_array($type->toString(), ['array', 'iterable'], true);
	}

	private static function calleeKeyOf(CallLike $call): ?string
	{
		if ($call instanceof MethodCall || $call instanceof NullsafeMethodCall || $call instanceof StaticCall) {
			return $call->name instanceof Identifier ? $call->name->toString() : null;
		}

		if ($call instanceof FuncCall) {
			return $call->name instanceof Name ? $call->name->toString() : null;
		}

		return null;
	}

	/**
	 * The wildcard component owned by the access a getter chain starts at (`$this['ctrl']->getForm()->addHidden()`).
	 *
	 * @return array{scope: string, owner: string, name: string}|null null when the chain does not start at a component
	 *     access or crosses a tree-mutating call, which recorded the root itself
	 */
	private function indirectAccessRoot(Expr $expr): ?array
	{
		$current = $expr;
		while (true) {
			if ($current instanceof MethodCall) {
				if ($current->name instanceof Identifier && self::isMutatingMethod($current->name->toString())) {
					return null;
				}

				$current = $current->var;
			} elseif ($current instanceof PropertyFetch || $current instanceof ArrayDimFetch) {
				$current = $current->var;
			} else {
				return null;
			}

			$access = $this->componentAccessChain($current);
			if ($access === null) {
				continue;
			}

			return $access['scope'] === RegistrationFact::OWNER_SELF
				? [
					'scope' => RegistrationFact::OWNER_COMPONENT,
					'owner' => $access['name'],
					'name' => RegistrationFact::MUTATED_ANY,
				]
				: [
					'scope' => RegistrationFact::OWNER_UNKNOWN,
					'owner' => '',
					'name' => RegistrationFact::MUTATED_ANY,
				];
		}
	}

	/**
	 * @param array{scope: string, owner: string, name: string} $access
	 */
	private static function accessKey(array $access): string
	{
		return $access['scope'] . "\0" . $access['owner'] . "\0" . $access['name'];
	}

	/**
	 * The names of the variables the method returns, closures excluded.
	 *
	 * @return array<string, true>
	 */
	public function returnedVariableNames(ClassMethod $method): array
	{
		return self::returnedVariableNamesOf($this->nodesOf($method));
	}

	/**
	 * The nodes of the function, memoized for the one read last: FileFactIndex asks every recognition of a method in a
	 * row.
	 */
	private function nodesOf(FunctionLike $function): FunctionNodes
	{
		if ($this->nodes === null || $this->nodesFunction !== $function) {
			$this->nodesFunction = $function;
			$this->names = null;
			$this->nodes = new FunctionNodes($function->getStmts() ?? []);
		}

		return $this->nodes;
	}

	/**
	 * @return array<string, true>
	 */
	private static function returnedVariableNamesOf(FunctionNodes $nodes): array
	{
		$names = [];
		foreach ($nodes->returns as $ret) {
			if (isset($nodes->innerIds[spl_object_id($ret)])) {
				continue;
			}

			if ($ret->expr instanceof Variable && is_string($ret->expr->name)) {
				$names[$ret->expr->name] = true;
			}
		}

		return $names;
	}

	/**
	 * A component access spelled as a literal offset or a literal getComponent() hop, decomposed into the accessed name
	 * and as much of its owner as syntax can name.
	 *
	 * @return array{scope: string, owner: string, name: string}|null null when the accessed name is not a literal
	 */
	private function componentAccessChain(Expr $expr): ?array
	{
		$access = $this->literalAccess($expr);
		if ($access === null) {
			return null;
		}

		if ($this->isThis($access['receiver'])) {
			return ['scope' => RegistrationFact::OWNER_SELF, 'owner' => '', 'name' => $access['name']];
		}

		$owner = $this->literalAccess($access['receiver']);
		if ($owner !== null && $this->isThis($owner['receiver'])) {
			return [
				'scope' => RegistrationFact::OWNER_COMPONENT,
				'owner' => $owner['name'],
				'name' => $access['name'],
			];
		}

		return ['scope' => RegistrationFact::OWNER_UNKNOWN, 'owner' => '', 'name' => $access['name']];
	}

	/**
	 * Whether an offset-written value is never an object, which makes the write an array write: Container::offsetSet()
	 * passes its value to addComponent(IComponent).
	 */
	private static function isNeverComponent(Expr $value): bool
	{
		if ($value instanceof Scalar || $value instanceof Array_ || $value instanceof Concat) {
			return true;
		}

		if ($value instanceof ConstFetch) {
			return in_array($value->name->toLowerString(), ['null', 'true', 'false'], true);
		}

		return $value instanceof Cast && !$value instanceof Cast\Object_;
	}

	private function isThis(Expr $expr): bool
	{
		return $expr instanceof Variable && $expr->name === 'this';
	}

	/**
	 * @return array{name: string, receiver: Expr}|null
	 */
	private function literalAccess(Expr $expr): ?array
	{
		if ($expr instanceof ArrayDimFetch) {
			$name = ComponentPath::offsetName($expr->dim);

			return $name === null ? null : ['name' => $name, 'receiver' => $expr->var];
		}

		if (
			$expr instanceof MethodCall
			&& $expr->name instanceof Identifier
			&& $expr->name->toString() === 'getComponent'
			&& !$expr->isPartialFunctionApplication()
		) {
			$args = $expr->getArgs();

			return isset($args[0]) && $args[0]->value instanceof String_
				? ['name' => $args[0]->value->value, 'receiver' => $expr->var]
				: null;
		}

		return null;
	}

	/**
	 * @param array{scope: string, owner: string, name: string} $access
	 * @param RegistrationFact::VIA_* $via
	 */
	private function mutationFact(
		string $className,
		array $access,
		?string $handOverCallee,
		string $methodName,
		string $via = RegistrationFact::VIA_INDIRECT
	): RegistrationFact
	{
		/** @var RegistrationFact::OWNER_* $scope */
		$scope = $access['scope'];

		return RegistrationFact::componentMutation(
			$className,
			$scope,
			$access['owner'],
			$access['name'],
			$handOverCallee,
			$methodName,
			$via,
		);
	}

	/**
	 * Whether the method may change the component tree, any `add*` (an extension method's body is not visible) or a
	 * removal, or the renderer of a form.
	 */
	private static function isMutatingMethod(string $name): bool
	{
		if ($name === 'removeComponent' || $name === 'offsetUnset' || strtolower($name) === 'setrenderer') {
			return true;
		}

		return RegisteringMethodName::matches($name);
	}

}
