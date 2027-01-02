<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Contradictions\DeclaredTypeJudge;
use OriPhpstan\Nette\Latte\Includes\ContextResolver;
use OriPhpstan\Nette\Latte\Includes\DeclaredVarsResolver;
use OriPhpstan\Nette\Latte\Includes\IncludeContractChecker;
use OriPhpstan\Nette\Latte\Includes\IncludeTarget;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\PathPattern;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\PrettyPrinter\Standard;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Type;
use PHPStan\Type\VerbosityLevel;
use Throwable;
use function array_key_exists;
use function count;
use function sprintf;

/**
 * Reports a value an include passes that the included template's declaration does not accept, typed where the include
 * stands; what a value known without the scope contradicts is IncludeContractChecker's.
 *
 * @implements Rule<MethodCall>
 */
final class IncludeTypeMismatchRule implements Rule
{

	public const POSSIBLE_MISMATCH = 'orisai.nette.latte.includePossibleTypeMismatch';

	private bool $enabled;

	private DeclaredTypeJudge $judge;

	private LatteUniverse $universe;

	private TemplateEdgeIndex $index;

	private ContextResolver $contextResolver;

	private IncludeContractChecker $contractChecker;

	private TypeStringResolver $typeStringResolver;

	private DeclaredVarsResolver $declaredVarsResolver;

	public function __construct(
		ConfigurationGuard $guard,
		DeclaredTypeJudge $judge,
		LatteUniverse $universe,
		TemplateEdgeIndex $index,
		ContextResolver $contextResolver,
		IncludeContractChecker $contractChecker,
		TypeStringResolver $typeStringResolver
	)
	{
		$guard->validate();
		$this->enabled = $guard->isLatteEnabled();
		$this->judge = $judge;
		$this->universe = $universe;
		$this->index = $index;
		$this->contextResolver = $contextResolver;
		$this->contractChecker = $contractChecker;
		$this->typeStringResolver = $typeStringResolver;
		$this->declaredVarsResolver = new DeclaredVarsResolver($index);
	}

	public function getNodeType(): string
	{
		return MethodCall::class;
	}

	/**
	 * @param MethodCall $node
	 * @param Scope&DependencyTracker $scope
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!$this->enabled
			|| !$node->name instanceof Identifier
			|| $node->name->toString() !== 'createTemplate'
			|| !TemplatePath::is($scope->getFile())
			|| count($node->getArgs()) < 2
		) {
			return [];
		}

		$includer = $this->universe->relativePath($scope->getFile());
		$site = $this->siteOf($includer, $node, $scope);
		$target = $site === null ? null : $this->index->headerFile($site);
		if ($site === null || $target === null) {
			return [];
		}

		$passed = self::passedBy($node->getArgs()[1]->value);
		$handedOn = $passed['inherits'] ? $this->contextResolver->contextFor($includer)->getVars() : [];
		$errors = [];
		foreach ($this->declaredVarsResolver->forFile($target) as $name => $description) {
			try {
				$declared = $this->typeStringResolver->resolve($description);
				$value = $this->valueOf($name, $passed['values'], $handedOn, $declared, $scope);
			} catch (Throwable $e) {
				continue;
			}

			if ($value === null || DeclaredTypeJudge::holdsMixed($value)) {
				continue;
			}

			foreach ([$declared, $value] as $type) {
				foreach ($type->getReferencedClasses() as $class) {
					$scope->trackClassDependency($class);
				}
			}

			$verdict = $this->judge->judge($declared, $value);
			$certain = $verdict === DeclaredTypeJudge::CONTRADICTS;
			if (
				(!$certain && $verdict !== DeclaredTypeJudge::MAY_NOT_FIT)
				|| $this->contractChecker->reportsMismatch($includer, $site, $name)
			) {
				continue;
			}

			$errors[] = RuleErrorBuilder::message(sprintf(
				$certain
					? "Variable $%s provided as %s does not match declared type %s in '%s'."
					: "Variable $%s provided as %s might not match declared type %s in '%s'.",
				$name,
				$value->describe(VerbosityLevel::getRecommendedLevelByType($declared, $value)),
				$description,
				$site->getResolvedPath(),
			))
				->identifier($certain ? IncludeContractChecker::MISMATCH : self::POSSIBLE_MISMATCH)
				->line($node->getStartLine())
				->build();
		}

		return $errors;
	}

	/**
	 * What the include passes under the name: its argument, else the includer's variable of the name, which a check
	 * around the include may have narrowed.
	 *
	 * @param array<string, Expr> $arguments
	 * @param array<string, string> $handedOn
	 */
	private function valueOf(string $name, array $arguments, array $handedOn, Type $declared, Scope $scope): ?Type
	{
		if (isset($arguments[$name])) {
			return $scope->getType($arguments[$name]);
		}

		if (!array_key_exists($name, $handedOn) || !$scope->hasVariableType($name)->yes()) {
			return null;
		}

		$whole = $this->typeStringResolver->resolve($handedOn[$name]);
		$here = $scope->getVariableType($name);

		// An assignment in the template changes the variable, not what the include passes.
		return $this->judge->judge($declared, $here) === DeclaredTypeJudge::FITS
			? null
			: ($whole->isSuperTypeOf($here)->yes() ? $here : $whole);
	}

	private function siteOf(string $includer, MethodCall $call, Scope $scope): ?IncludeTarget
	{
		$name = $call->getArgs()[0]->value;
		$strings = $scope->getType($name)->getConstantStrings();
		$target = count($strings) === 1 ? $this->universe->targetPath($includer, $strings[0]->getValue()) : null;
		// PHPStan types a constant path of `__DIR__` as any string, so such a target is compared as written.
		$patterns = $target === null ? PathPattern::ofExpression((new Standard())->prettyPrintExpr($name)) : [];

		foreach ($this->index->outgoingSites($includer) as $site) {
			if (
				$site->getLatteLine() !== $call->getStartLine()
				|| $site->getBlock() !== null
				|| $site->getKind() !== IncludeTarget::KIND_STATIC_FILE
			) {
				continue;
			}

			if (
				$site->getResolvedPath() === $target
				|| ($patterns !== [] && PathPattern::ofExpression($site->getRawTarget()) === $patterns)
			) {
				return $site;
			}
		}

		return null;
	}

	/**
	 * @return array{values: array<string, Expr>, inherits: bool} `inherits`: whether the variables of the includer
	 *         follow the arguments, and no argument is of an unknown name
	 */
	private static function passedBy(Expr $params): array
	{
		$inherits = false;
		$known = true;
		$values = [];
		if ($params instanceof Plus) {
			$inherits = true;
			$params = $params->left;
		}

		foreach ($params instanceof Array_ ? $params->items : [] as $item) {
			if ($item->key instanceof String_ && !$item->unpack) {
				$values[$item->key->value] = $item->value;
			} else {
				$known = false;
				$values = [];
			}
		}

		return [
			'values' => $values,
			'inherits' => $known && ($inherits || !$params instanceof Array_),
		];
	}

}
