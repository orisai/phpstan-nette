<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function is_string;
use function sprintf;
use function ucfirst;

// A template variable read that PHP code assigns on some paths only is possibly undefined, under an identifier of its
// own and with the reason; one assigned only after the render is undefined, with the render named; an unknown one
// where a renderer assigns variables the trace cannot name is possibly undefined. A read inside isset(), empty() or
// `??` - and so {ifset} - is not reported, as for PHPStan's own undefined variables, whose messages
// PathVariableIgnoreExtension drops for the same reads.
/**
 * @implements Rule<Variable>
 */
final class PathVariableRule implements Rule
{

	public const POSSIBLY_UNDEFINED = 'orisai.nette.latte.possiblyUndefinedVariable';

	public const UNDEFINED = 'variable.undefined';

	private string $file = '';

	/** @var array<string, true> */
	private array $reported = [];

	public function getNodeType(): string
	{
		return Variable::class;
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (
			!is_string($node->name)
			|| $scope->isInExpressionAssign($node)
			|| $scope->isUndefinedExpressionAllowed($node)
		) {
			return [];
		}

		$verdict = PathVariableIgnoreExtension::verdict($node, $scope);
		if ($verdict === null) {
			return [];
		}

		[$identifier, $reason] = $verdict;
		$name = $node->name;
		$message = $identifier === self::UNDEFINED
			? sprintf('Undefined variable: $%s', $name)
			: sprintf('Variable $%s might not be defined.', $name);
		$tip = ucfirst($reason) . '.';

		// Each context of the template is a clone of its body: one read reports once.
		if ($scope->getFile() !== $this->file) {
			$this->file = $scope->getFile();
			$this->reported = [];
		}

		$key = $node->getStartLine() . "\0" . $message;
		if (isset($this->reported[$key])) {
			return [];
		}

		$this->reported[$key] = true;

		return [
			RuleErrorBuilder::message($message)
				->identifier($identifier)
				->tip($tip)
				->build(),
		];
	}

}
