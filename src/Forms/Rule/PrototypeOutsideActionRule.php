<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Support\AiLog;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Node\InFunctionNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Type\ObjectType;
use function array_merge;
use function in_array;
use function is_string;
use function preg_match;
use function strtolower;

/**
 * Counts what code does to components of another component's inside; reports nothing.
 *
 * @implements Rule<Node>
 */
final class PrototypeOutsideActionRule implements Rule
{

	/** @var array<string, list<Expr>> */
	private array $assigned = [];

	/** @var array<string, list<Expr>> */
	private array $top = [];

	private string $file = '';

	private ReflectionProvider $reflectionProvider;

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getNodeType(): string
	{
		return Node::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!AiLog::skips('actions')) {
			return [];
		}

		if ($node instanceof FileNode) {
			$this->file = $scope->getFile();
			$this->assigned = $this->top = $this->assignments($node->getNodes());

			return [];
		}

		if ($node instanceof InClassMethodNode || $node instanceof InFunctionNode) {
			$this->assigned = $this->assignments($node->getOriginalNode()->stmts ?? []);

			return [];
		}

		if ($node instanceof MethodCall && $node->name instanceof Identifier) {
			$name = $node->name->toString();
			$this->judge($node, $node->var, self::kindOf($name), $name, $scope);
			foreach ($node->isFirstClassCallable() ? [] : $node->getArgs() as $arg) {
				$this->handed($node, $arg->value, $name, $scope);
			}
		} elseif ($node instanceof Expr\StaticCall && $node->name instanceof Identifier && !$node->isFirstClassCallable()) {
			foreach ($node->getArgs() as $arg) {
				$this->handed($node, $arg->value, $node->name->toString(), $scope);
			}
		} elseif ($node instanceof Assign && $node->var instanceof ArrayDimFetch) {
			$target = $node->var->var;
			if ($target instanceof PropertyFetch && $target->name instanceof Identifier && preg_match('~^on[A-Z]~', $target->name->toString()) === 1) {
				$this->judge($node, $target->var, 'handler', $target->name->toString(), $scope);
			} elseif ($this->is($scope, $target, 'Nette\ComponentModel\IContainer')) {
				$this->judge($node, $target, 'add', '[]=', $scope);
			}
		} elseif ($node instanceof Node\Stmt\Unset_) {
			foreach ($node->vars as $var) {
				if ($var instanceof ArrayDimFetch && $this->is($scope, $var->var, 'Nette\ComponentModel\IContainer')) {
					$this->judge($node, $var->var, 'remove', 'unset', $scope);
				}
			}
		} elseif ($node instanceof PropertyFetch && $node->name instanceof Identifier && in_array($node->name->toString(), ['value', 'values'], true)) {
			$this->judge($node, $node->var, 'read', $node->name->toString(), $scope);
		}

		return [];
	}

	private static function kindOf(string $name): ?string
	{
		$lower = strtolower($name);
		if (in_array($lower, ['adderror'], true)) {
			return 'error';
		}

		if (preg_match('~^(addrule|addcondition|addconditionon|addfilter|endcondition|elsecondition)$~', $lower) === 1) {
			return 'change';
		}

		if (preg_match('~^add[a-z_]~', $lower) === 1) {
			return 'add';
		}

		if ($lower === 'removecomponent' || $lower === 'offsetunset') {
			return 'remove';
		}

		if (in_array($lower, ['setdefaults', 'setvalues', 'setdefaultvalue', 'setvalue', 'reset'], true)) {
			return 'values';
		}

		if (preg_match('~^set[a-z]~', $lower) === 1) {
			return 'change';
		}

		if (in_array($lower, ['getvalues', 'getvalue', 'getunsafevalues', 'getuntrustedvalues', 'issubmitted', 'issuccess', 'isvalid', 'gethttpdata', 'geterrors', 'haserrors', 'isfilled'], true)) {
			return 'read';
		}

		return null;
	}

	private function handed(Node $at, Expr $value, string $callee, Scope $scope): void
	{
		if (!$value instanceof ArrayDimFetch && !$value instanceof MethodCall && !$value instanceof Variable && !$value instanceof PropertyFetch) {
			return;
		}

		if ($value instanceof Variable && $value->name === 'this') {
			return;
		}

		if ($this->is($scope, $value, 'Nette\ComponentModel\IComponent')) {
			$this->judge($at, $value, 'handed', $callee, $scope);
		}
	}

	private function judge(Node $at, Expr $receiver, ?string $kind, string $name, Scope $scope): void
	{
		if ($kind !== null && preg_match('~^(add(Text|TextArea|Password|Hidden|Select|MultiSelect|RadioList|CheckboxList|Checkbox|Submit|Button|Upload|Container|Component|Email|Integer|Dynamic|Protection|Group)|removeComponent|setDefaults|setDefaultValue)$~', $name) === 1 && $scope->getType($receiver) instanceof \PHPStan\Type\MixedType) {
			AiLog::log('untyped', ['kind' => $kind, 'name' => $name, 'file' => $scope->getFile(), 'line' => $at->getStartLine()]);
		}

		if ($kind === null || !$this->is($scope, $receiver, 'Nette\ComponentModel\IComponent')) {
			return;
		}

		$hops = $this->path($receiver, $scope, 0);
		$form = $this->is($scope, $receiver, 'Nette\Forms\Container') || $this->is($scope, $receiver, 'Nette\Forms\IControl') || $this->is($scope, $receiver, 'Nette\Forms\Control');
		$crossing = null;
		foreach ($hops as $hop) {
			if ($hop[0] === 'cross') {
				$crossing = $hop;
			}
		}

		$function = $scope->getFunction();
		AiLog::log('action', [
			'crossing' => $crossing,
			'root' => $hops === [] ? null : $hops[0][0],
			'kind' => $kind,
			'name' => $name,
			'form' => $form,
			'file' => $scope->getFile(),
			'line' => $at->getStartLine(),
			'class' => $scope->isInClass() ? $scope->getClassReflection()->getName() : null,
			'function' => $function === null ? null : $function->getName(),
			'closure' => $scope->isInAnonymousFunction(),
		]);
	}

	/**
	 * @return list<array{string, 1?: string|null, 2?: string}>
	 */
	private function path(Expr $expr, Scope $scope, int $depth): array
	{
		if ($depth > 8) {
			return [['deep']];
		}

		if ($expr instanceof Variable) {
			if ($expr->name === 'this') {
				return [['this']];
			}

			$found = [];
			foreach (is_string($expr->name) ? $this->assigned[$expr->name] ?? [] : [] as $value) {
				$found = array_merge($found, $this->path($value, $scope, $depth + 1));
			}

			return $found === [] ? [['param']] : $found;
		}

		if ($expr instanceof ArrayDimFetch) {
			return $this->child($expr->var, $expr->dim instanceof String_ ? $expr->dim->value : null, $scope, $depth);
		}

		if ($expr instanceof MethodCall && $expr->name instanceof Identifier) {
			$name = strtolower($expr->name->toString());
			if ($name === 'getcomponent') {
				$arg = $expr->isFirstClassCallable() ? null : ($expr->getArgs()[0]->value ?? null);

				return $this->child($expr->var, $arg instanceof String_ ? $arg->value : null, $scope, $depth);
			}

			if (in_array($name, ['getform', 'getparent', 'getpresenter', 'lookup', 'getcontrol'], true)
				&& !($name === 'getform' && $this->is($scope, $expr->var, 'Nette\Application\UI\Component'))
			) {
				return array_merge($this->path($expr->var, $scope, $depth + 1), [['up', $name]]);
			}

			if (preg_match('~^(add|set|end|else)~', $name) === 1) {
				return $this->path($expr->var, $scope, $depth + 1);
			}

			if ($this->is($scope, $expr->var, 'Nette\Application\UI\Component') && !$this->isOwn($expr->var, $scope)) {
				return [['cross', $this->className($scope, $expr->var), $name . '()']];
			}

			return $expr->var instanceof Variable && $expr->var->name === 'this' ? [['this']] : [['call', $name]];
		}

		if ($expr instanceof PropertyFetch && $expr->name instanceof Identifier) {
			if ($expr->var instanceof Variable && $expr->var->name === 'this') {
				return [['this']];
			}

			if ($this->is($scope, $expr->var, 'Nette\Application\UI\Component') && !$this->isOwn($expr->var, $scope)) {
				return [['cross', $this->className($scope, $expr->var), '$' . $expr->name->toString()]];
			}

			return $this->path($expr->var, $scope, $depth + 1);
		}

		if ($expr instanceof Assign) {
			return $this->path($expr->expr, $scope, $depth + 1);
		}

		if ($expr instanceof Expr\New_) {
			return [['new']];
		}

		return [['other']];
	}

	/**
	 * @return list<array{string, 1?: string|null, 2?: string}>
	 */
	private function child(Expr $holder, ?string $name, Scope $scope, int $depth): array
	{
		$before = $this->path($holder, $scope, $depth + 1);
		if ($this->is($scope, $holder, 'Nette\Application\UI\Component') && !$this->isOwn($holder, $scope)) {
			$before[] = ['cross', $this->className($scope, $holder), $name ?? '*'];
		}

		return $before;
	}

	private function isOwn(Expr $expr, Scope $scope): bool
	{
		return $expr instanceof Variable && $expr->name === 'this';
	}

	private function className(Scope $scope, Expr $expr): string
	{
		return $scope->getType($expr)->describe(\PHPStan\Type\VerbosityLevel::typeOnly());
	}

	private function is(Scope $scope, Expr $expr, string $class): bool
	{
		return $this->reflectionProvider->hasClass($class) && (new ObjectType($class))->isSuperTypeOf($scope->getType($expr))->yes();
	}

	/**
	 * @param array<Node> $nodes
	 * @return array<string, list<Expr>>
	 */
	private function assignments(array $nodes): array
	{
		$found = [];
		foreach ((new NodeFinder())->findInstanceOf($nodes, Assign::class) as $assign) {
			if ($assign->var instanceof Variable && is_string($assign->var->name)) {
				$found[$assign->var->name][] = $assign->expr;
			}
		}

		return $found;
	}

}
