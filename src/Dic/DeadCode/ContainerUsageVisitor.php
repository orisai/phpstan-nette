<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Dic\DeadCode;

use Nette\DI\Container;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeVisitorAbstract;
use function array_pop;
use function is_string;
use function ltrim;
use function spl_object_id;
use function strncmp;
use function strtolower;

final class ContainerUsageVisitor extends NodeVisitorAbstract
{

	/** @var array<string, array<string, true>> */
	private array $usages = [];

	/** @var array<string, string> */
	private array $localTypes = [];

	/** @var list<array<string, string>> */
	private array $scopeStack = [];

	/** @var array<int, string> */
	private array $ghostInitializers = [];

	/** @var array<string, string> lower-cased service factory method => the class it declares to return */
	private array $serviceTypes = [];

	/** @var list<array{string, string}> service name, called method */
	private array $serviceCalls = [];

	public function enterNode(Node $node): ?Node
	{
		if ($node instanceof ClassMethod) {
			$this->recordServiceType($node);
			$this->pushScope([]);

			return null;
		}

		if ($node instanceof Closure) {
			$scope = $this->closureScope($node);
			$ghost = $this->ghostInitializers[spl_object_id($node)] ?? null;
			$service = $node->params[0]->var ?? null;
			if ($ghost !== null && $service instanceof Variable && is_string($service->name)) {
				$scope[$service->name] = $ghost;
			}

			$this->pushScope($scope);

			return null;
		}

		if ($node instanceof ArrowFunction) {
			$this->pushScope($this->withoutParams($this->localTypes, $node->params));

			return null;
		}

		if ($node instanceof Assign) {
			$this->recordLocalTypeBinding($node);

			return null;
		}

		if ($node instanceof New_) {
			$this->recordConstruction($node);

			return null;
		}

		if ($node instanceof MethodCall) {
			$this->recordGhostInitializer($node);
			$this->recordMethodCall($node);

			return null;
		}

		if ($node instanceof StaticCall) {
			$this->recordStaticCall($node);

			return null;
		}

		return null;
	}

	public function leaveNode(Node $node): ?Node
	{
		if ($node instanceof ClassMethod || $node instanceof Closure || $node instanceof ArrowFunction) {
			$this->popScope();
		}

		return null;
	}

	public function afterTraverse(array $nodes): ?array
	{
		foreach ($this->serviceCalls as [$service, $method]) {
			$className = $this->serviceTypes[strtolower(Container::getMethodName($service))] ?? null;
			if ($className !== null) {
				$this->markUsed($className, $method);
			}
		}

		$this->serviceCalls = [];

		return null;
	}

	/**
	 * @return array<string, array<string, true>>
	 */
	public function getUsages(): array
	{
		return $this->usages;
	}

	/**
	 * @param array<string, string> $scope
	 */
	private function pushScope(array $scope): void
	{
		$this->scopeStack[] = $this->localTypes;
		$this->localTypes = $scope;
	}

	private function popScope(): void
	{
		$this->localTypes = array_pop($this->scopeStack) ?? [];
	}

	/**
	 * The variables of a closure's body: only those named in its use() clause carry their outer type in.
	 *
	 * @return array<string, string>
	 */
	private function closureScope(Closure $closure): array
	{
		$useNames = [];

		foreach ($closure->uses as $use) {
			if (is_string($use->var->name)) {
				$useNames[$use->var->name] = true;
			}
		}

		$scope = [];

		foreach ($this->localTypes as $name => $type) {
			if (isset($useNames[$name])) {
				$scope[$name] = $type;
			}
		}

		return $this->withoutParams($scope, $closure->params);
	}

	/**
	 * @param array<string, string> $scope
	 * @param array<Param> $params
	 * @return array<string, string>
	 */
	private function withoutParams(array $scope, array $params): array
	{
		foreach ($params as $param) {
			if ($param->var instanceof Variable && is_string($param->var->name)) {
				unset($scope[$param->var->name]);
			}
		}

		return $scope;
	}

	private function recordConstruction(New_ $new): void
	{
		if (!$new->class instanceof Name) {
			return;
		}

		$this->markUsed($this->className($new->class), '__construct');
	}

	private function recordLocalTypeBinding(Assign $assign): void
	{
		if (
			!$assign->var instanceof Variable
			|| !is_string($assign->var->name)
			|| !$assign->expr instanceof New_
			|| !$assign->expr->class instanceof Name
		) {
			return;
		}

		$this->localTypes[$assign->var->name] = $this->className($assign->expr->class);
	}

	/**
	 * Records the parameter of a lazy service's ghost initializer (nette/di 3.2.4+, PHP 8.4) as the class it builds.
	 */
	private function recordGhostInitializer(MethodCall $call): void
	{
		$initializer = $call->getArgs()[0]->value ?? null;
		if (
			!$call->name instanceof Identifier
			|| $call->name->toLowerString() !== 'newlazyghost'
			|| !$initializer instanceof Closure
			|| !$call->var instanceof New_
			|| !$call->var->class instanceof Name
			|| strtolower($this->className($call->var->class)) !== 'reflectionclass'
		) {
			return;
		}

		$class = $call->var->getArgs()[0]->value ?? null;
		if (
			$class instanceof ClassConstFetch
			&& $class->class instanceof Name
			&& $class->name instanceof Identifier
			&& $class->name->toLowerString() === 'class'
		) {
			$this->ghostInitializers[spl_object_id($initializer)] = $this->className($class->class);
		}
	}

	private function recordServiceType(ClassMethod $method): void
	{
		$name = $method->name->toString();
		if (strncmp($name, 'createService', 13) === 0 && $method->returnType instanceof Name) {
			$this->serviceTypes[strtolower($name)] = $this->className($method->returnType);
		}
	}

	private function recordMethodCall(MethodCall $call): void
	{
		$service = $this->serviceName($call->var);
		if ($service !== null && $call->name instanceof Identifier) {
			$this->serviceCalls[] = [$service, $call->name->toString()];

			return;
		}

		if (
			!$call->var instanceof Variable
			|| !is_string($call->var->name)
			|| !$call->name instanceof Identifier
		) {
			return;
		}

		$className = $this->localTypes[$call->var->name] ?? null;

		if ($className === null) {
			return;
		}

		$this->markUsed($className, $call->name->toString());
	}

	/**
	 * The name of the service a `$this->getService('<name>')` call of the container gets.
	 */
	private function serviceName(Node $expr): ?string
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->var instanceof Variable
			|| $expr->var->name !== 'this'
			|| !$expr->name instanceof Identifier
			|| $expr->name->toLowerString() !== 'getservice'
		) {
			return null;
		}

		$name = $expr->getArgs()[0]->value ?? null;

		return $name instanceof String_ && $name->value !== '' ? $name->value : null;
	}

	private function recordStaticCall(StaticCall $call): void
	{
		if (
			!$call->class instanceof Name
			|| $call->class->isSpecialClassName()
			|| !$call->name instanceof Identifier
		) {
			return;
		}

		$this->markUsed($this->className($call->class), $call->name->toString());
	}

	private function className(Name $name): string
	{
		return ltrim($name->toString(), '\\');
	}

	private function markUsed(string $className, string $methodName): void
	{
		$this->usages[$className][strtolower($methodName)] = true;
	}

}
