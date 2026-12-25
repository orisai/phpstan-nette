<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Component\ContainerModel;
use OriPhpstan\Nette\Forms\Component\SubmitterContext;
use OriPhpstan\Nette\Forms\Component\ValuesOrigin;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use OriPhpstan\Nette\Forms\Type\FormMappedValuesType;
use OriPhpstan\Nette\Forms\Type\FormValuesObjectShapeType;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use function array_unique;
use function implode;
use function in_array;
use function sprintf;

/**
 * Reports a read of a form field the values may not hold: an omitted or disabled control, one added, disabled or omitted
 * on some paths only, or one a scoped button that may have submitted the form leaves out.
 *
 * @implements Rule<Expr>
 */
final class FormValueReadRule implements Rule
{

	private const ON_SOME_PATHS = 'The values are mapped by setMappedType() on some paths only, or to another class.';

	private const GUARD = 'Read it inside isset() or ??, or after a condition checking it.';

	private ConfigurationGuard $guard;

	private bool $enabled;

	private ContainerModel $model;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ContainerModel $model)
	{
		// Validated on first use: an ignore-error extension holds the rule, and PHPStan builds those before the reflection
		// provider knows the analysed paths.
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
		$alternatives = self::alternatives($values);
		if ($alternatives !== null) {
			return $this->alternativeRead($alternatives, $name, $node, $scope);
		}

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

			return $absence === null ? [] : [$this->crateError($name, $absence)];
		}

		if (!$values instanceof FormMappedValuesType || !self::mayStayUninitialized($values, $name)) {
			return [];
		}

		$absence = $this->absence($values->getFormShape(), $name, $node, $scope);

		return $absence === null ? [] : [$this->mappedError($values, $name, $absence)];
	}

	/**
	 * The values of a form mapped on some paths only, or to one class of several.
	 *
	 * @return list<FormValuesObjectShapeType|FormMappedValuesType>|null null for any other type
	 */
	private static function alternatives(Type $values): ?array
	{
		if (!$values instanceof UnionType) {
			return null;
		}

		$alternatives = [];
		foreach ($values->getTypes() as $type) {
			if (!$type instanceof FormValuesObjectShapeType && !$type instanceof FormMappedValuesType) {
				return null;
			}

			$alternatives[] = $type;
		}

		return $alternatives;
	}

	/**
	 * One finding for a read of a field missing in any of the alternatives, certain only where it is in all.
	 *
	 * @param list<FormValuesObjectShapeType|FormMappedValuesType> $alternatives
	 * @return list<IdentifierRuleError>
	 */
	private function alternativeRead(array $alternatives, string $name, Expr $node, Scope $scope): array
	{
		$certain = true;
		$crate = $mapped = null;
		foreach ($alternatives as $values) {
			$absence = $values instanceof FormMappedValuesType && !self::mayStayUninitialized($values, $name)
				? null
				: $this->absence($values->getFormShape(), $name, $node, $scope);
			$certain = $certain && $absence !== null && $absence[0];
			if ($absence !== null && $values instanceof FormMappedValuesType) {
				$mapped ??= [$values, $absence[1]];
			} elseif ($absence !== null) {
				$crate ??= $absence[1];
			}
		}

		if ($crate !== null && ($certain || $mapped === null)) {
			return [$this->crateError(
				$name,
				[
					$certain,
					[
						...$crate,
						$mapped === null
							? self::ON_SOME_PATHS
							: sprintf('Mapped to %s, reading it throws.', $mapped[0]->getClassName()),
					],
				],
			)];
		}

		return $mapped === null
			? []
			: [$this->mappedError(
				$mapped[0],
				$name,
				[$certain, $certain ? $mapped[1] : [...$mapped[1], self::ON_SOME_PATHS]],
			)];
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function arrayRead(ArrayDimFetch $node, Scope $scope): array
	{
		$name = ComponentPath::offsetName($node->dim);
		if ($name === null) {
			return [];
		}

		$receiver = $scope->getType($node->var);
		if ($receiver instanceof FormValuesObjectShapeType) {
			$absence = $this->absence($receiver->getFormShape(), $name, $node, $scope);

			return $absence === null ? [] : [$this->crateError($name, $absence)];
		}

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

	private function valuesOrigin(Expr $values, Expr $read, Scope $scope, bool $array): ?FormShape
	{
		return (new ValuesOrigin($this->model))->shape($values, $read, $scope, $array);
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
			$unknown = self::unknownField($shape, $name);

			return $unknown === null || $unknown[0] || !$this->established($read, $name, $scope)
				? $unknown
				: [false, [self::flagsUnknown($shape)]];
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
				implode(', ', array_unique($scoped)),
			);
		}

		if ($base->getPresence() === Certainty::MAYBE && !$this->established($read, $name, $scope)) {
			$causes[] = 'The control is added on some paths only.';
		}

		if ($base->getOmission() === Certainty::MAYBE || $base->getOmission() === Certainty::UNKNOWN) {
			$causes[] = 'The control is disabled or omitted on some paths only.';
		}

		return $causes === [] ? null : [$certain, $causes];
	}

	/**
	 * Whether a guard of the control proves it exists; it proves nothing of its flags.
	 */
	private function established(Expr $read, string $name, Scope $scope): bool
	{
		return ($read instanceof PropertyFetch || $read instanceof NullsafePropertyFetch || $read instanceof ArrayDimFetch)
			&& (new ControlExistence($this->model))->established($read, $name, $scope);
	}

	private static function flagsUnknown(FormShape $shape): string
	{
		$reasons = $shape->getUnknown()->getReasons();
		if (in_array(UnknownReason::REGISTERED_OUTSIDE_FACTORY, $shape->getUnknown()->getNameReasons(), true)) {
			$reasons[] = UnknownReason::REGISTERED_OUTSIDE_FACTORY;
		}

		return sprintf(
			'The control exists here, but the analysis does not know whether it is disabled, omitted or out of a'
			. ' validation scope: the form shape is opened by: %s.',
			implode(',', $reasons),
		);
	}

	/**
	 * A name the shape has no field of: certainly missing from a closed shape, possibly from an open one, whose fields
	 * the analysis does not all know.
	 *
	 * @return array{bool, list<string>}|null
	 */
	private static function unknownField(FormShape $shape, string $name): ?array
	{
		if (isset($shape->getContainers()[$name]) || isset($shape->getReplicators()[$name])) {
			return null;
		}

		$reasons = $shape->getUnknown()->getReasons();
		if (in_array(UnknownReason::REGISTERED_OUTSIDE_FACTORY, $shape->getUnknown()->getNameReasons(), true)) {
			$reasons[] = UnknownReason::REGISTERED_OUTSIDE_FACTORY;
		}

		if ($reasons === []) {
			return [true, [sprintf("The form has no field '%s'.", $name)]];
		}

		return [
			false,
			[
				sprintf(
					'The form may have fields the analysis does not know, its shape is opened by: %s.',
					implode(',', $reasons),
				),
			],
		];
	}

	/**
	 * Whether the property is typed without a default in a class mapped through its properties, so an unset one stays
	 * uninitialized.
	 */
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
	private function mappedError(FormMappedValuesType $values, string $name, array $absence): IdentifierRuleError
	{
		return $this->error(
			sprintf(
				"Property %s::\$%s %s uninitialized: form field '%s' %s missing from the values, and reading it throws.",
				$values->getClassName(),
				$name,
				$absence[0] ? 'is' : 'may be',
				$name,
				$absence[0] ? 'is' : 'may be',
			),
			$absence,
		);
	}

	/**
	 * @param array{bool, list<string>} $absence
	 */
	private function crateError(string $name, array $absence): IdentifierRuleError
	{
		return $this->error(
			sprintf(
				"Form field '%s' %s missing from the values: reading it warns and gives null.",
				$name,
				$absence[0] ? 'is' : 'may be',
			),
			$absence,
		);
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
