<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\MultipleNodeTypesRule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_reverse;
use function count;
use function substr;

/**
 * Reports an `isset($form['x'])`, `empty($form['x'])` or `$form['x'] ?? …` whose answer the shape already knows (held or
 * buildable by a factory: always, neither: never).
 *
 * @implements MultipleNodeTypesRule<Expr>
 */
final class FormExistenceCheckConstantRule implements MultipleNodeTypesRule
{

	private const OFFSET_EXISTS = 'offsetExists';

	private bool $enabled;

	private ExistenceCheckHop $hop;

	private ContainerModel $model;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ReflectionProvider $reflectionProvider,
		ContainerModel $model,
		?OverriddenReads $overridden = null
	)
	{
		$this->model = $model;
		$guard->validate();
		$this->enabled = $enabled;
		$this->hop = new ExistenceCheckHop($reflectionProvider, $overridden);
	}

	public function getNodeType(): string
	{
		return Expr::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [Isset_::class, Empty_::class, MethodCall::class, Coalesce::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		if ($node instanceof Isset_) {
			$errors = [];
			foreach ($node->vars as $var) {
				if (!$var instanceof ArrayDimFetch || $var->dim === null) {
					continue;
				}

				foreach ($this->classifyChain(
					$var->var,
					$var->dim,
					$node,
					'in isset()',
					$scope,
					$var->getStartLine(),
				) as $error) {
					$errors[] = $error;
				}
			}

			return $errors;
		}

		if ($node instanceof Empty_) {
			$checked = $node->expr;

			return $checked instanceof ArrayDimFetch && $checked->dim !== null
				? $this->classifyChain($checked->var, $checked->dim, $node, 'in empty()', $scope)
				: [];
		}

		if ($node instanceof Coalesce) {
			$left = $node->left;
			if (!$left instanceof ArrayDimFetch || $left->dim === null) {
				return [];
			}

			return $this->classifyChain($left->var, $left->dim, $node, 'on left side of ??', $scope);
		}

		if (
			!$node instanceof MethodCall
			|| $node->isPartialFunctionApplication()
			|| !$node->name instanceof Identifier
			|| $node->name->toString() !== self::OFFSET_EXISTS
		) {
			return [];
		}

		$args = $node->getArgs();
		if (!isset($args[0]) || $args[0]->unpack) {
			return [];
		}

		return $this->classifyChain($node->var, $args[0]->value, $node, 'in offsetExists()', $scope);
	}

	/**
	 * Classifies the whole offset chain the check walks: never where one hop is provably absent, the innermost such hop
	 * reported, always only where every hop is provably present.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @return list<IdentifierRuleError>
	 */
	private function classifyChain(
		Expr $receiver,
		Expr $offset,
		Expr $check,
		string $spelling,
		Scope $scope,
		?int $line = null
	): array
	{
		$judged = $this->judged($receiver, $offset, $check, $scope);

		return $judged === null || $judged[1] === Certainty::MAYBE
			? []
			: $this->report(
				$judged[0],
				$spelling,
				$judged[1] === Certainty::HAPPENS,
				$judged[3],
				$line ?? $check->getStartLine(),
			);
	}

	/**
	 * Whether the rule decides the check's whole chain, so that PHPStan's finding is not needed: a possible answer
	 * decides too, but where only a child added on some paths makes it one, which the code around the check may guard.
	 *
	 * @param Scope&DependencyTracker $scope
	 */
	public function decides(ArrayDimFetch $check, Scope $scope): bool
	{
		$judged = $this->enabled && $check->dim !== null
			? $this->judged($check->var, $check->dim, null, $scope)
			: null;

		return $judged !== null && !$judged[2];
	}

	/**
	 * @param Scope&DependencyTracker $scope
	 * @param Expr|null $check the expression checking, null where only whether every hop can be judged matters
	 * @return array{string, Certainty::HAPPENS|Certainty::MAYBE|Certainty::NEVER, bool, bool}|null the name of the
	 *   innermost hop never held, else of the outermost one, whether the answer is possible only because a child is added
	 *   on some paths, and whether the check creates a row of a replicator; null where a hop cannot be judged
	 */
	private function judged(Expr $receiver, Expr $offset, ?Expr $check, Scope $scope): ?array
	{
		$hops = [[$receiver, $offset]];
		$inner = $receiver;
		while ($inner instanceof ArrayDimFetch && $inner->dim !== null) {
			$hops[] = [$inner->var, $inner->dim];
			$inner = $inner->var;
		}

		$name = null;
		$known = $this->hop->isOfForm($receiver, $scope);
		// PHPStan answers a node of the check's left side with null already removed, a copy of it with its own type.
		$readsLast = $check instanceof Coalesce || $check instanceof Empty_;
		$held = $scope->getType(clone $inner)->isNull()->no();
		$added = true;
		$creates = false;
		foreach (array_reverse($hops) as $index => [$from, $dim]) {
			$hop = $this->hop->presence($from, $dim, $scope);
			if ($hop === null) {
				$known = false;

				continue;
			}

			[$name, $presence, $removable, $created] = $hop;
			if ($presence === Certainty::NEVER) {
				return [$name, Certainty::NEVER, false, false];
			}

			$added = $added && $presence === Certainty::HAPPENS;
			$held = $held
				&& !(($index < count($hops) - 1 || $readsLast) && $this->hop->isReadOverridden(
					$from,
					$scope,
				))
				&& !(($removable || $creates) && $check !== null && $this->maybeRemoved($from, $name, $check, $scope));
			$creates = $creates || $created;
		}

		return $known && $name !== null
			? [$name, $held && $added ? Certainty::HAPPENS : Certainty::MAYBE, $held && !$added, $creates]
			: null;
	}

	/**
	 * Whether the code around the check may have removed the child from a form the trace does not follow to the check.
	 */
	private function maybeRemoved(Expr $receiver, string $name, Expr $check, Scope $scope): bool
	{
		return substr($scope->getFile(), -4) === '.php' && ReadPoint::maybeRemovedBefore(
			$this->model->fileStatements($scope),
			$check,
			$receiver,
			$name,
			static fn (Expr $container): bool => !$scope->getType($container)->isObject()->no(),
		);
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function report(string $name, string $spelling, bool $exists, bool $creates, int $line): array
	{
		if ($exists) {
			$error = RuleErrorBuilder::message("Form component '$name' $spelling always exists.")
				->identifier('orisai.nette.component.constantExistenceCheck')
				->line($line);
			if ($creates) {
				$error->tip(
					'The replicator creates a row it lacks when the row is read, by the check too. Iterate the rows to know'
						. ' which exist.',
				);
			}

			return [$error->build()];
		}

		$factory = ContainerLazyRead::factoryMethodFor($name);

		return [
			RuleErrorBuilder::message("Form component '$name' $spelling never exists.")
				->identifier('orisai.nette.component.constantExistenceCheck')
				->tip(
					$factory === null
						? 'Nette resolves no factory for a name not starting with a lowercase letter, so the check cannot build one either.'
						: "The form declares no $factory(), so the check cannot build one either.",
				)
				->line($line)
				->build(),
		];
	}

}
