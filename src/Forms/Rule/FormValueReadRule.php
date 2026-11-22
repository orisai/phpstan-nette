<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Component\SubmitterContext;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Type\FormMappedValuesType;
use OriPhpstan\Nette\Forms\Type\FormValuesObjectShapeType;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use function implode;
use function in_array;
use function is_string;
use function sprintf;

/**
 * A read of a form field the values may not hold — an omitted or disabled control, one added, disabled or omitted on
 * some paths only, one a scoped button that may have submitted the form leaves out: from an ArrayHash (a warning,
 * null), an array (a missing key) or a mapped object (an uninitialized property, which throws). isset(), ??, a
 * condition checking the field before the read and a condition proving which button submitted the form guard it.
 *
 * @implements Rule<Expr>
 */
final class FormValueReadRule implements Rule
{

	private const GUARD = 'Read it inside isset() or ??, or after a condition checking it.';

	private ConfigurationGuard $guard;

	private bool $enabled;

	private ContainerModel $model;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ContainerModel $model)
	{
		// An ignore-error extension holds the rule, and PHPStan builds those before the reflection provider knows the
		// analysed paths (the stub validator), so validate on first use.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->model = $model;
	}

	public function getNodeType(): string
	{
		return Expr::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		return $this->errorsAt($node, $scope);
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function errorsAt(Node $node, Scope $scope): array
	{
		if (
			!$this->enabled
			|| (!$node instanceof PropertyFetch && !$node instanceof NullsafePropertyFetch && !$node instanceof ArrayDimFetch)
			|| $scope->isInExpressionAssign($node)
			|| $scope->isUndefinedExpressionAllowed($node)
			|| $scope->hasExpressionType($node)->yes()
		) {
			return [];
		}

		$this->guard->validate();

		return $scope instanceof DependencyTracker
			? $this->model->trackDependencies($scope, fn (): array => $this->processNodeUntracked($node, $scope))
			: $this->processNodeUntracked($node, $scope);
	}

	/**
	 * @param PropertyFetch|NullsafePropertyFetch|ArrayDimFetch $node
	 * @return list<IdentifierRuleError>
	 */
	private function processNodeUntracked(Expr $node, Scope $scope): array
	{
		if ($node instanceof ArrayDimFetch) {
			return $this->arrayRead($node, $scope);
		}

		if (!$node->name instanceof Identifier) {
			return [];
		}

		$name = $node->name->toString();
		// A narrowed receiver (property_exists()) is not the values' own type any more, and is left alone.
		$values = $scope->getType($node->var);
		$crateShape = $values instanceof FormValuesObjectShapeType ? $values->getFormShape() : null;
		if (
			$crateShape === null
			&& !$values instanceof FormMappedValuesType
			&& $values->isObject()->yes()
			&& !$values->hasInstanceProperty($name)->yes()
		) {
			$crateShape = $this->valuesOrigin($node->var, $node, $scope, false);
		}

		if ($crateShape !== null) {
			$absence = $this->absence($crateShape, $name, $node, $scope);

			return $absence === null ? [] : [
				$this->error(
					sprintf(
						"Form field '%s' %s missing from the values: reading it warns and gives null.",
						$name,
						$absence[0] ? 'is' : 'may be',
					),
					$absence,
				),
			];
		}

		if (!$values instanceof FormMappedValuesType || !self::mayStayUninitialized($values, $name)) {
			return [];
		}

		$absence = $this->absence($values->getFormShape(), $name, $node, $scope);

		return $absence === null ? [] : [
			$this->error(
				sprintf(
					"Property %s::\$%s %s uninitialized: form field '%s' %s missing from the values, and reading it throws.",
					$values->getClassName(),
					$name,
					$absence[0] ? 'is' : 'may be',
					$name,
					$absence[0] ? 'is' : 'may be',
				),
				$absence,
			),
		];
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function arrayRead(ArrayDimFetch $node, Scope $scope): array
	{
		if (!$node->dim instanceof String_) {
			return [];
		}

		$name = $node->dim->value;
		$receiver = $scope->getType($node->var);
		if (
			!$receiver->isConstantArray()->yes()
			|| $receiver->hasOffsetValueType(
				new ConstantStringType($name),
			)->yes()
		) {
			return [];
		}

		$shape = $this->valuesOrigin($node->var, $node, $scope, true);
		if ($shape === null) {
			return [];
		}

		$absence = $this->absence($shape, $name, $node, $scope);
		if ($absence === null || $absence[0]) {
			return [];
		}

		return [
			$this->error(sprintf("Form field '%s' may be missing from the values array.", $name), $absence),
		];
	}

	// The form shape of the values a read reads: a getValues() call, a variable it was last assigned to before
	// the read, or the values parameter of an event handler.
	private function valuesOrigin(Expr $values, Expr $read, Scope $scope, bool $array): ?FormShape
	{
		if (self::isValuesCall($values, $array)) {
			return $this->model->resolveFormShapeFromExpression($values->var, $scope);
		}

		if (!$values instanceof Variable || !is_string($values->name)) {
			return null;
		}

		$function = $this->model->enclosingFunctionAt($read, $scope);
		if ($function === null) {
			return null;
		}

		$last = null;
		foreach ((new NodeFinder())->findInstanceOf($function->getStmts() ?? [], Assign::class) as $assign) {
			if (
				$assign->var instanceof Variable
				&& $assign->var->name === $values->name
				&& $assign->getEndFilePos() < $read->getStartFilePos()
				&& ($last === null || $assign->getStartFilePos() > $last->getStartFilePos())
			) {
				$last = $assign;
			}
		}

		if ($last !== null) {
			return self::isValuesCall($last->expr, $array)
				? $this->model->resolveFormShapeFromExpression($last->expr->var, $scope)
				: null;
		}

		return $this->model->resolveEventCallbackFormShape($values, $scope);
	}

	/**
	 * @phpstan-assert-if-true MethodCall $expr
	 */
	private static function isValuesCall(Expr $expr, bool $array): bool
	{
		if (
			!$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| !in_array($expr->name->toLowerString(), ['getvalues', 'getuntrustedvalues', 'getunsafevalues'], true)
		) {
			return false;
		}

		$first = $expr->getArgs()[0]->value ?? null;
		$asArray = ($first instanceof String_ && $first->value === 'array')
			|| ($first instanceof Node\Expr\ConstFetch && $first->name->toLowerString() === 'true');

		return $array ? $asArray : $first === null;
	}

	/**
	 * Whether the field may be missing where it is read, certainly or possibly, and why.
	 *
	 * @return array{bool, list<string>}|null
	 */
	private function absence(FormShape $shape, string $name, Expr $read, Scope $scope): ?array
	{
		$slot = $shape->getSlots()[$name] ?? null;
		if ($slot === null) {
			return null;
		}

		$base = $slot->getBeforeScopes();
		if ($base->isOmitted()) {
			return [true, ['The control is disabled or omitted.']];
		}

		$certain = false;
		$scoped = [];
		$reaching = (new SubmitterContext($this->model))->reachingAt($shape, $read, $scope);
		foreach ($base->getScopedOutBy() as $key => $submitter) {
			if (!isset($reaching[$key])) {
				continue;
			}

			$certain = $certain || $reaching[$key];
			$scoped[] = $submitter->describe();
		}

		$causes = [];
		if ($scoped !== []) {
			$causes[] = sprintf(
				'The validation scope of %s leaves it out; $button->isSubmittedBy() checks which button submitted the form.',
				implode(', ', $scoped),
			);
		}

		if ($base->getPresence() === Certainty::MAYBE) {
			$causes[] = 'The control is added on some paths only.';
		}

		if ($base->getOmission() === Certainty::MAYBE || $base->getOmission() === Certainty::UNKNOWN) {
			$causes[] = 'The control is disabled or omitted on some paths only.';
		}

		return $causes === [] ? null : [$certain, $causes];
	}

	// A typed property without a default of a class mapped through its properties: an unset one stays uninitialized.
	private static function mayStayUninitialized(FormMappedValuesType $values, string $name): bool
	{
		$class = $values->getClassReflection();
		if ($class === null || !$class->getNativeReflection()->hasProperty($name)) {
			return false;
		}

		$constructor = $class->getNativeReflection()->getConstructor();
		if ($constructor !== null && $constructor->getNumberOfParameters() > 0) {
			return false;
		}

		$property = $class->getNativeReflection()->getProperty($name);

		return $property->isPublic() && !$property->isStatic() && $property->hasType() && !$property->hasDefaultValue();
	}

	/**
	 * @param array{bool, list<string>} $absence
	 */
	private function error(string $message, array $absence): IdentifierRuleError
	{
		return RuleErrorBuilder::message($message)
			->identifier($absence[0] ? 'orisai.nette.forms.missingValue' : 'orisai.nette.forms.possiblyMissingValue')
			->tip(implode(' ', $absence[1]) . ($absence[0] ? '' : ' ' . self::GUARD))
			->build();
	}

}
