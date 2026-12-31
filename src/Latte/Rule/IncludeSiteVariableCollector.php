<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Compile\BlockMethodName;
use OriPhpstan\Nette\Latte\Includes\ContextResolver;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\TemplatePath;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use function is_string;

/**
 * A template variable read without a check of its existence that some include sites leave out, per such site:
 * [includer, line, the site's target, variable, template, line of the read].
 *
 * @implements Collector<Variable, list<array{string, int, string, string, string}>>
 */
final class IncludeSiteVariableCollector implements Collector
{

	private const MAIN_METHOD = 'latteMain';

	private ContextResolver $contextResolver;

	private LatteUniverse $universe;

	public function __construct(ContextResolver $contextResolver, LatteUniverse $universe)
	{
		$this->contextResolver = $contextResolver;
		$this->universe = $universe;
	}

	public function getNodeType(): string
	{
		return Variable::class;
	}

	/**
	 * @param Variable $node
	 * @return list<array{string, int, string, string, string}>|null
	 */
	public function processNode(Node $node, Scope $scope)
	{
		$file = $scope->getFile();
		if (
			!is_string($node->name)
			|| !TemplatePath::is($file)
			|| $scope->isInExpressionAssign($node)
			|| $scope->isUndefinedExpressionAllowed($node)
		) {
			return null;
		}

		$verdict = PathVariableIgnoreExtension::verdict($node, $scope);
		if ($verdict === null || $verdict[0]) {
			return null;
		}

		$template = $this->universe->relativePath($file);
		$context = $this->contextResolver->contextFor($template);
		$function = $scope->getFunctionName();
		if ($function !== self::MAIN_METHOD) {
			foreach ($this->contextResolver->blockContextsFor($template) as $blockName => $blockContext) {
				if (BlockMethodName::of($blockName) === $function) {
					$context = $blockContext;
				}
			}
		}

		$entries = [];
		foreach ($context->getOmitted()[$node->name] ?? [] as [$includer, $line, $target]) {
			$entries[] = [$includer, $line, $target, $node->name, $template];
		}

		return $entries === [] ? null : SentText::encode($entries);
	}

}
