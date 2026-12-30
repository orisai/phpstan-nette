<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ReadFollowUpNodeVisitor;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\OverriddenReads;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Rule\Effects\ScopedBodies;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Support\SentText;
use OriPhpstan\Trace\Hierarchy\Finality;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PHPStan\Analyser\CollectedDataEmitter;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\MultipleNodeTypesRule;

/**
 * @implements MultipleNodeTypesRule<Expr>
 */
final class FormShapeUnknownAccessRule implements MultipleNodeTypesRule
{

	private bool $enabled;

	private FormReadJudge $judge;

	private ChildExistence $existence;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ContainerModel $model,
		ReflectionProvider $reflectionProvider,
		ChildExistence $existence,
		FormShapes $shapes,
		ScopedBodies $scoped,
		?Finality $finality = null,
		?OverriddenReads $overridden = null,
		?ReadConditions $conditions = null
	)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->judge = new FormReadJudge(
			$model,
			$reflectionProvider,
			$existence,
			$shapes,
			$scoped,
			$finality,
			$overridden,
			$conditions,
		);
		$this->existence = $existence;
	}

	public function getNodeType(): string
	{
		return Expr::class; // @codeCoverageIgnore PHPStan dispatches a MultipleNodeTypesRule by getNodeTypes()
	}

	public function getNodeTypes(): array
	{
		return [PropertyFetch::class, ArrayDimFetch::class, MethodCall::class];
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		$verdict = $this->judge->judge($node, $scope);
		$pending = $verdict->getPending();
		if ($pending !== null) {
			$this->pend($pending[0], $pending[1], $node, $pending[2], $scope, $pending[3], $pending[4], $pending[5]);
		}

		return $verdict->getErrors();
	}

	/**
	 * @param non-empty-list<array{string, string, non-empty-list<string>, bool}> $instances
	 * @param Certainty::* $closed
	 * @param array{string, string, bool}|null $override
	 */
	private function pend(
		array $instances,
		string $name,
		Expr $node,
		bool $caught,
		Scope $scope,
		string $closed,
		?array $override,
		?string $subclassReason
	): void
	{
		if (!$scope instanceof CollectedDataEmitter) {
			return; // @codeCoverageIgnore every scope PHPStan hands a rule emits collected data
		}

		$partials = [];
		$subclassReasons = $subclassReason === null ? [] : [$subclassReason];
		foreach ($instances as [$owner, $path, $classes, $created]) {
			$this->existence->profile($owner, $scope);
			foreach ($classes as $class) {
				$this->existence->profile($class, $scope);
			}

			$partial = [Certainty::MAYBE, [], $closed, $subclassReasons, $owner, $path . '-' . $name, $classes];
			if ($created) {
				$partial[7] = true;
			}

			$partials[] = $partial;
		}

		$scope->emitCollectedData(FormPendingExistenceCollector::class, SentText::encode([
			$caught ? FormExistencePendingJudgement::CAUGHT_READ : FormExistencePendingJudgement::READ,
			$name,
			$node->getStartLine(),
			$partials,
			ReadFollowUpNodeVisitor::followUp($node, $scope),
			...($override === null ? [] : [$override]),
		]));
	}

}
