<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Rule;

use OriPhpstan\Nette\Latte\Runtime\PathVariables;
use OriPhpstan\Nette\Latte\TemplatePath;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Constant\ConstantStringType;
use function count;
use function is_string;

// What the template prologue's marker array says about a variable read: why it might not be defined, why it is
// undefined, why the variable set is not known completely.
final class PathVariableReasons
{

	private function __construct()
	{
	}

	public static function of(Variable $node, Scope $scope, string $prefix): ?string
	{
		if (
			!is_string($node->name)
			|| $node->name === PathVariables::MARKER
			|| !TemplatePath::is($scope->getFile())
			|| !$scope->hasVariableType(PathVariables::MARKER)->yes()
		) {
			return null;
		}

		$key = $prefix === PathVariables::OPEN_KEY ? $prefix : $prefix . $node->name;
		$marker = $scope->getVariableType(PathVariables::MARKER);
		$offset = new ConstantStringType($key);
		if (!$marker->hasOffsetValueType($offset)->yes()) {
			return null;
		}

		$reasons = $marker->getOffsetValueType($offset)->getConstantStrings();

		return count($reasons) === 1 ? $reasons[0]->getValue() : null;
	}

}
