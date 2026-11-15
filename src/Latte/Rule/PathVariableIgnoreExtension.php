<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Runtime\PathVariables;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Error;
use PHPStan\Analyser\IgnoreErrorExtension;
use PHPStan\Analyser\Scope;
use function in_array;
use function is_string;
use function preg_match;
use function sprintf;

// PHPStan's own message for a template variable read PathVariableRule reports with its reason: "might not be
// defined" for a variable PHP assigns on some paths only, "Undefined variable" for one assigned only after the render
// or, where a renderer assigns variables the trace cannot name, for an unknown one - and for the latter also an
// isset(), empty() or `??` PHPStan calls never defined.
final class PathVariableIgnoreExtension implements IgnoreErrorExtension
{

	private const EXISTENCE_IDENTIFIERS = ['isset.variable', 'empty.variable', 'nullCoalesce.variable'];

	public function shouldIgnore(Error $error, Node $node, Scope $scope): bool
	{
		$identifier = $error->getIdentifier();
		if ($identifier === PathVariableRule::UNDEFINED) {
			return $node instanceof Variable
				&& is_string($node->name)
				&& in_array(
					$error->getMessage(),
					[
						sprintf('Undefined variable: $%s', $node->name),
						sprintf('Variable $%s might not be defined.', $node->name),
					],
					true,
				)
				&& self::verdict($node, $scope) !== null;
		}

		if (
			!in_array($identifier, self::EXISTENCE_IDENTIFIERS, true)
			|| preg_match('~^Variable \$(\w+) .* is never defined\.$~', $error->getMessage(), $match) !== 1
		) {
			return false;
		}

		$variable = new Variable($match[1]);

		return $scope->hasVariableType($match[1])->no()
			&& PathVariableReasons::of($variable, $scope, PathVariables::OPEN_KEY) !== null;
	}

	/**
	 * @return array{string, string}|null identifier and reason
	 */
	public static function verdict(Variable $node, Scope $scope): ?array
	{
		if (!is_string($node->name)) {
			return null;
		}

		$defined = $scope->hasVariableType($node->name);
		if ($defined->maybe()) {
			$reason = PathVariableReasons::of($node, $scope, PathVariables::MAYBE_PREFIX);

			return $reason === null ? null : [PathVariableRule::POSSIBLY_UNDEFINED, $reason];
		}

		if (!$defined->no()) {
			return null;
		}

		$late = PathVariableReasons::of($node, $scope, PathVariables::LATE_PREFIX);
		if ($late !== null) {
			return [PathVariableRule::UNDEFINED, $late];
		}

		$open = PathVariableReasons::of($node, $scope, PathVariables::OPEN_KEY);

		return $open === null ? null : [PathVariableRule::POSSIBLY_UNDEFINED, $open];
	}

}
