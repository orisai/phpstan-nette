<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Postprocess\DeclarationInjector;
use OriPhpstan\Nette\Latte\Postprocess\Eliminator\BlockDispatchEliminator;
use OriPhpstan\Nette\Latte\Postprocess\FilterRewriter;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Rules\FileDependenciesRuleError;
use PHPStan\Rules\FileRuleError;
use PHPStan\Rules\FixableNodeRuleError;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\LineRuleError;
use PHPStan\Rules\MetadataRuleError;
use PHPStan\Rules\NonIgnorableRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Rules\TipRuleError;
use function array_map;
use function count;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function sprintf;

/**
 * Wraps every rule: drops the fixes of an error a template would receive, words an error on a template by the template
 * and appends the tip naming what generated the code; an error reported at the end of a run is valid UTF-8.
 *
 * @template TNodeType of Node
 * @implements Rule<TNodeType>
 */
final class LatteProvenanceTipRule implements Rule
{

	/** The findings about what the template's author wrote, not about the code generated for a tag. */
	private const WRITTEN = [
		LatteDebugDumpRule::IDENTIFIER,
		RenderTypeMismatchRule::MISMATCH,
		RenderTypeMismatchRule::POSSIBLE_MISMATCH,
	];

	/** @var Rule<TNodeType> */
	private Rule $rule;

	private TemplateEdgeIndex $templateEdgeIndex;

	/**
	 * @param Rule<TNodeType> $rule
	 */
	public function __construct(Rule $rule, TemplateEdgeIndex $templateEdgeIndex)
	{
		$this->rule = $rule;
		$this->templateEdgeIndex = $templateEdgeIndex;
	}

	public function getNodeType(): string
	{
		return $this->rule->getNodeType();
	}

	/**
	 * @param TNodeType $node
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		$errors = $this->rule->processNode($node, $scope);
		if ($errors === []) {
			return $errors;
		}

		if (!TemplatePath::is($scope->getFile())) {
			// PHPStan drops the bytes that are not valid UTF-8 from what a worker reports, but not in the main process.
			$isAtEnd = $this->rule->getNodeType() === CollectedDataNode::class;
			foreach ($errors as $i => $error) {
				if (self::fixReachesTemplate($error) || ($isAtEnd && !self::isPrintable($error))) {
					$errors[$i] = self::rebuild($error, null, $scope);
				}
			}

			return $errors;
		}

		if ($node->getAttribute(BlockDispatchEliminator::HANDED) === true) {
			return [];
		}

		$tip = self::tipOf($node, $scope, $this->templateEdgeIndex);
		$kept = [];
		$wording = null;
		$helperWording = null;
		foreach ($errors as $error) {
			if (
				TemplateWording::isOfCompiledCode($error->getIdentifier(), $error->getMessage())
				|| HelperWording::isOfCompiledCode($error, $node)
				|| self::isOfInferredType($error, $node)
			) {
				continue;
			}

			if ($wording === null && self::namesCompiledCode($error)) {
				$wording = TemplateWording::of($scope->getClassReflection());
			}

			if ($helperWording === null && self::namesHelper($error)) {
				$helperWording = new HelperWording(
					$node,
					$this->templateEdgeIndex->factsFor($scope->getFile())->getLineMacros(),
				);
			}

			$kept[] = self::rebuild(
				$error,
				in_array($error->getIdentifier(), self::WRITTEN, true) ? null : $tip,
				$scope,
				$wording,
				$helperWording,
			);
		}

		return $kept;
	}

	/**
	 * Whether the generic class without its types comes from the PHP code the type of a variable was inferred from.
	 */
	private static function isOfInferredType(IdentifierRuleError $error, Node $node): bool
	{
		if (
			$error->getIdentifier() !== 'missingType.generics'
			|| !$node instanceof InClassMethodNode // @phpstan-ignore phpstanApi.instanceofAssumption
			|| preg_match('~ has parameter \$(\w+) with generic ~', $error->getMessage(), $match) !== 1
		) {
			return false;
		}

		foreach ($node->getOriginalNode()->params as $param) {
			if ($param->var instanceof Variable && $param->var->name === $match[1]) {
				return $param->getAttribute(DeclarationInjector::INFERRED_TYPE) === true;
			}
		}

		return false;
	}

	/** The tip naming the filter, function or macro whose generated code the node is; null for a function call. */
	public static function tipOf(Node $node, Scope $scope, TemplateEdgeIndex $templateEdgeIndex): ?string
	{
		$filterName = $node->getAttribute(FilterRewriter::FILTER_PROVENANCE_ATTRIBUTE);
		$renderers = $node->getAttribute(FilterRewriter::VARIANT_RENDERERS_ATTRIBUTE);
		$registeredBy = is_array($renderers) && $renderers !== []
			? sprintf(' as %s registers it', implode(' and ', $renderers))
			: '';
		if (is_string($filterName)) {
			return sprintf('Generated by the |%s filter%s.', $filterName, $registeredBy);
		}

		// Before the line's macros, which a function called inside another tag on the same line would inherit.
		$functionName = $node->getAttribute(FilterRewriter::FUNCTION_PROVENANCE_ATTRIBUTE);
		if (is_string($functionName)) {
			return $registeredBy === ''
				? null
				: sprintf('Generated by the %s() function%s.', $functionName, $registeredBy);
		}

		$line = $node->getStartLine();
		if ($line < 1) {
			return null;
		}

		$macros = $templateEdgeIndex->factsFor($scope->getFile())->getLineMacros()[$line] ?? [];

		return self::macroTip($macros);
	}

	/**
	 * The tip naming every macro of the line with its column: the line map does not say which one produced the node.
	 *
	 * @param list<array{name: string, column: int}> $macros
	 */
	private static function macroTip(array $macros): ?string
	{
		if ($macros === []) {
			return null;
		}

		if (count($macros) === 1) {
			return sprintf('Generated by the {%s} macro at column %d.', $macros[0]['name'], $macros[0]['column']);
		}

		$occurrences = implode(', ', array_map(
			static fn (array $macro): string => sprintf('{%s} at column %d', $macro['name'], $macro['column']),
			$macros,
		));

		return sprintf('Generated by a macro on this line: %s.', $occurrences);
	}

	private static function fixReachesTemplate(IdentifierRuleError $error): bool
	{
		if (!$error instanceof FixableNodeRuleError) {
			return false;
		}

		if ($error instanceof FileRuleError && TemplatePath::is($error->getFile())) {
			return true;
		}

		foreach ($error->getNodeFixes() as $nodeFix) {
			if ($nodeFix->file !== null && TemplatePath::is($nodeFix->file)) {
				return true;
			}
		}

		return false;
	}

	private static function isPrintable(IdentifierRuleError $error): bool
	{
		$text = $error->getMessage() . ($error instanceof TipRuleError ? $error->getTip() : '');

		return SentText::printable($text) === $text;
	}

	private static function namesCompiledCode(IdentifierRuleError $error): bool
	{
		return TemplateWording::concerns($error->getMessage())
			|| ($error instanceof TipRuleError && TemplateWording::concerns($error->getTip()));
	}

	private static function namesHelper(IdentifierRuleError $error): bool
	{
		return HelperWording::concerns($error->getMessage())
			|| ($error instanceof TipRuleError && HelperWording::concerns($error->getTip()));
	}

	/**
	 * The error without its fix, which a template cannot take, in the given wordings and with the tip appended; the error
	 * itself where there is none of them.
	 */
	private static function rebuild(
		IdentifierRuleError $error,
		?string $tip,
		DependencyTracker $scope,
		?TemplateWording $wording = null,
		?HelperWording $helperWording = null
	): IdentifierRuleError
	{
		if (
			$tip === null
			&& $wording === null
			&& $helperWording === null
			&& !$error instanceof FixableNodeRuleError
			&& self::isPrintable($error)
		) {
			return $error;
		}

		$message = $error->getMessage();
		$existingTip = $error instanceof TipRuleError ? $error->getTip() : null;
		if ($wording !== null) {
			$message = $wording->reword($message);
			$existingTip = $existingTip === null ? null : $wording->reword($existingTip);
		}

		if ($helperWording !== null) {
			$message = $helperWording->reword($message);
			$existingTip = $existingTip === null ? null : $helperWording->reword($existingTip);
		}

		if ($error instanceof FileDependenciesRuleError) {
			foreach ($error->getFileDependencies() as $file) {
				$scope->trackFileDependency($file);
			}
		}

		$builder = RuleErrorBuilder::message(SentText::printable($message))
			->identifier($error->getIdentifier());

		$tips = $tip !== null && $existingTip !== null ? $existingTip . "\n" . $tip : $tip ?? $existingTip;
		if ($tips !== null) {
			$builder->tip(SentText::printable($tips));
		}

		if ($error instanceof LineRuleError) {
			$builder->line($error->getLine());
		}

		if ($error instanceof MetadataRuleError) {
			$builder->metadata($error->getMetadata());
		}

		if ($error instanceof NonIgnorableRuleError) {
			$builder->nonIgnorable();
		}

		if ($error instanceof FileRuleError) {
			$builder->file($error->getFile(), $error->getFileDescription());
		}

		return $builder->build();
	}

}
