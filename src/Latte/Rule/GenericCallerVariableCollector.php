<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\RendererVariables;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use function array_key_exists;
use function is_string;

/**
 * A template variable read the template does not certainly define, per render passing the template to a method
 * rendering what its callers pass that it lacks in: [site, caller, method, template, variable, null or the reason].
 *
 * @implements Collector<Variable, list<array{string, string, string, string, string, string|null}>>
 */
final class GenericCallerVariableCollector implements Collector
{

	private RendererVariables $variables;

	private LatteUniverse $universe;

	public function __construct(RendererVariables $variables, LatteUniverse $universe)
	{
		$this->variables = $variables;
		$this->universe = $universe;
	}

	public function getNodeType(): string
	{
		return Variable::class;
	}

	/**
	 * @param Variable $node
	 * @return list<array{string, string, string, string, string, string|null}>|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		$file = $scope->getFile();
		if (
			!is_string($node->name)
			|| $node->name === 'this'
			|| !TemplatePath::is($file)
			|| $scope->isInExpressionAssign($node)
			|| $scope->isUndefinedExpressionAllowed($node)
			|| $scope->hasVariableType($node->name)->yes()
		) {
			return null;
		}

		$template = $this->universe->relativePath($file);
		$lacking = [];
		foreach ($this->variables->callerChecksFor($template) as $check) {
			if (!array_key_exists($node->name, $check['vars'])) {
				$lacking[] = [$check['site'], $check['caller'], $check['method'], $template, $node->name, null];
			} elseif (is_string($check['vars'][$node->name])) {
				$lacking[] = [
					$check['site'],
					$check['caller'],
					$check['method'],
					$template,
					$node->name,
					$check['vars'][$node->name],
				];
			}
		}

		return $lacking === [] ? null : SentText::encode($lacking);
	}

}
