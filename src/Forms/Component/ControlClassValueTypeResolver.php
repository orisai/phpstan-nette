<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Type\ControlClassValues;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\NeverType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

// `$control->getValue()` of a control the Forms shape does not know (a processor iterating a form's controls): what the
// control's class may hold (ControlClassValues), narrowed by what the method declares. Runs after
// FormControlGetValueTypeResolver, so a shape's answer wins; a narrowing of the read itself (isFilled()) is the scope's.
final class ControlClassValueTypeResolver implements ExpressionTypeResolverExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, bool $enabled)
	{
		$this->guard = $guard;
		$this->enabled = $enabled;
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (
			!$this->enabled
			|| !$expr instanceof MethodCall
			|| !$expr->name instanceof Identifier
			|| $expr->name->toLowerString() !== 'getvalue'
			|| $expr->isPartialFunctionApplication()
			|| $expr->getArgs() !== []
			|| $scope->hasExpressionType($expr)->yes()
		) {
			return null;
		}

		$this->guard->validate();
		$receiver = $scope->getType($expr->var);
		$classes = $receiver->isObject()->yes() ? $receiver->getObjectClassReflections() : [];
		if ($classes === []) {
			return null;
		}

		$types = [];
		foreach ($classes as $class) {
			$type = ControlClassValues::valueType($class);
			if ($type === null) {
				return null;
			}

			$types[] = $type;
		}

		$declared = $receiver->getMethod('getValue', $scope)->getVariants()[0]->getReturnType();
		$type = TypeCombinator::intersect(TypeCombinator::union(...$types), $declared);

		return $type instanceof NeverType ? null : $type;
	}

}
