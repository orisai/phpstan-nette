<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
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

/**
 * Reports an `isset($form['x'])` whose answer the shape already knows (held or buildable by a factory: always,
 * neither: never), and the left side of a `??` that never exists.
 *
 * @implements MultipleNodeTypesRule<Expr>
 */
final class FormExistenceCheckConstantRule implements MultipleNodeTypesRule
{

	private const OFFSET_EXISTS = 'offsetExists';

	private bool $enabled;

	private ExistenceCheckHop $hop;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ReflectionProvider $reflectionProvider,
		?OverriddenReads $overridden = null
	)
	{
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
		return [Isset_::class, MethodCall::class, Coalesce::class];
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

				foreach ($this->classifyChain($var->var, $var->dim, $var, 'in isset()', $scope, true) as $error) {
					$errors[] = $error;
				}
			}

			return $errors;
		}

		if ($node instanceof Coalesce) {
			$left = $node->left;
			if (!$left instanceof ArrayDimFetch || $left->dim === null) {
				return [];
			}

			return $this->classifyChain($left->var, $left->dim, $node, 'on the left side of ??', $scope, false);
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

		return $this->classifyChain($node->var, $args[0]->value, $node, 'in offsetExists()', $scope, true);
	}

	/**
	 * Classifies the whole offset chain the check walks: never where one hop is provably absent, the innermost such hop
	 * reported, always only where every hop is provably present.
	 *
	 * @param Scope&DependencyTracker $scope
	 * @param bool $always whether a chain whose every hop is present is reported
	 * @return list<IdentifierRuleError>
	 */
	private function classifyChain(
		Expr $receiver,
		Expr $offset,
		Expr $reported,
		string $spelling,
		Scope $scope,
		bool $always
	): array
	{
		$hops = [[$receiver, $offset]];
		$inner = $receiver;
		while ($inner instanceof ArrayDimFetch && $inner->dim !== null) {
			$hops[] = [$inner->var, $inner->dim];
			$inner = $inner->var;
		}

		$everyHopHeld = true;
		$outermostName = null;
		foreach (array_reverse($hops) as $index => $hop) {
			$judged = $this->hop->presence($hop[0], $hop[1], $scope);
			if ($judged === null) {
				$everyHopHeld = false;

				continue;
			}

			if ($judged[1] === Certainty::NEVER) {
				return $this->report($judged[0], $spelling, false, $reported);
			}

			$everyHopHeld = $everyHopHeld && $judged[1] === Certainty::HAPPENS;

			if ($index === count($hops) - 1) {
				$outermostName = $judged[0];
			}
		}

		return $always && $everyHopHeld && $outermostName !== null
			? $this->report($outermostName, $spelling, true, $reported)
			: [];
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function report(string $name, string $spelling, bool $exists, Expr $reported): array
	{
		if ($exists) {
			return [
				RuleErrorBuilder::message("Form component '$name' $spelling always exists.")
					->identifier('orisai.nette.component.constantExistenceCheck')
					->line($reported->getStartLine())
					->build(),
			];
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
				->line($reported->getStartLine())
				->build(),
		];
	}

}
