<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Cache\LatteRenderFactsValueExtension;
use OriPhpstan\Nette\Latte\Contradictions\DeclaredTypeJudge;
use OriPhpstan\Nette\Latte\Includes\FactoryProvidedVars;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use function array_keys;
use function in_array;
use function sprintf;
use function strtolower;

/**
 * Reports a value given to a property of the template class Nette creates for the class where the type of `$template`
 * does not name that class, so PHPStan has no property to compare the value with.
 *
 * @implements Rule<Expr>
 */
final class TemplateWriteTypeRule implements Rule
{

	private bool $enabled;

	private DeclaredTypeJudge $judge;

	private FactoryProvidedVars $factoryProvidedVars;

	private TypeStringResolver $typeStringResolver;

	public function __construct(
		ConfigurationGuard $guard,
		DeclaredTypeJudge $judge,
		FactoryProvidedVars $factoryProvidedVars,
		TypeStringResolver $typeStringResolver
	)
	{
		$guard->validate();
		$this->enabled = $guard->isLatteEnabled();
		$this->judge = $judge;
		$this->factoryProvidedVars = $factoryProvidedVars;
		$this->typeStringResolver = $typeStringResolver;
	}

	public function getNodeType(): string
	{
		return Expr::class;
	}

	/**
	 * @param Expr $node
	 * @param Scope&DependencyTracker $scope
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$class = $this->enabled ? $scope->getClassReflection() : null;
		if ($class === null || $scope->isInTrait() || !$class->is(Control::class)) {
			return [];
		}

		[$template, $values] = self::writesOf($node);
		$type = $template === null || $values === [] ? null : $scope->getType($template);
		foreach (array_keys($values) as $name) {
			if ($type === null || self::declares($type, $name)) {
				unset($values[$name]);
			}
		}

		if ($values === []) {
			return [];
		}

		$scope->trackValueDependency(LatteRenderFactsValueExtension::class, SentText::encode($class->getName()));
		$declared = $this->factoryProvidedVars->declaredVariablesOf($class->getName());
		if (
			$declared === null
			|| $declared[1] === null
			|| in_array($declared[0], [DefaultTemplate::class, BridgeTemplate::class], true)
		) {
			return [];
		}

		$scope->trackClassDependency($declared[0]);
		$errors = [];
		foreach ($values as $name => $value) {
			if (!isset($declared[1][$name])) {
				continue;
			}

			$error = $this->compare(
				$declared[0] . '::$' . $name,
				$this->typeStringResolver->resolve($declared[1][$name]),
				$scope->getType($value),
				$value->getStartLine(),
			);
			if ($error !== null) {
				$errors[] = $error;
			}
		}

		return $errors;
	}

	private static function declares(Type $template, string $property): bool
	{
		foreach ($template->getObjectClassReflections() as $class) {
			if ($class->hasNativeProperty($property)) {
				return true;
			}
		}

		return false;
	}

	private function compare(string $property, Type $declared, Type $value, int $line): ?IdentifierRuleError
	{
		$verdict = $this->judge->judge($declared, $value);
		if ($verdict !== DeclaredTypeJudge::CONTRADICTS && $verdict !== DeclaredTypeJudge::MAY_NOT_FIT) {
			return null;
		}

		$certain = $verdict === DeclaredTypeJudge::CONTRADICTS;
		$level = VerbosityLevel::getRecommendedLevelByType($declared, $value);

		return RuleErrorBuilder::message(sprintf(
			$certain ? 'Property %s (%s) does not accept %s.' : 'Property %s (%s) might not accept %s.',
			$property,
			$declared->describe($level),
			$value->describe($level),
		))
			->identifier($certain ? RenderTypeMismatchRule::MISMATCH : RenderTypeMismatchRule::POSSIBLE_MISMATCH)
			->line($line)
			->build();
	}

	/**
	 * @return array{Expr|null, array<string, Expr>} the template of `$this` and the values given to its variables
	 */
	private static function writesOf(Node $node): array
	{
		if (
			$node instanceof Assign
			&& $node->var instanceof PropertyFetch
			&& $node->var->name instanceof Identifier
			&& self::isOwnTemplate($node->var->var)
		) {
			return [$node->var->var, [$node->var->name->toString() => $node->expr]];
		}

		if (
			!$node instanceof MethodCall
			|| !$node->name instanceof Identifier
			|| $node->isPartialFunctionApplication()
			|| !in_array(strtolower($node->name->toString()), ['render', 'rendertostring'], true)
			|| !self::isOwnTemplate($node->var)
		) {
			return [null, []];
		}

		$params = $node->getArgs()[1]->value ?? null;
		$values = [];
		foreach ($params instanceof Array_ ? $params->items : [] as $item) {
			if ($item->key instanceof String_) {
				$values[$item->key->value] = $item->value;
			}
		}

		return [$node->var, $values];
	}

	private static function isOwnTemplate(Expr $expr): bool
	{
		return ($expr instanceof PropertyFetch || $expr instanceof MethodCall)
			&& $expr->var instanceof Variable
			&& $expr->var->name === 'this'
			&& $expr->name instanceof Identifier
			&& strtolower($expr->name->toString()) === ($expr instanceof PropertyFetch ? 'template' : 'gettemplate');
	}

}
