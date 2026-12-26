<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\ComponentModel\IComponent;
use Nette\Utils\ArrayHash;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Type\FormMappedValuesType;
use OriPhpstan\Nette\Forms\Type\FormValuesProjector;
use OriPhpstan\Nette\Support\NativeRead;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ExpressionTypeResolverExtension;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use stdClass;
use function is_string;
use function ltrim;

final class FormValuesParamTypeResolver implements ExpressionTypeResolverExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	private ContainerModel $model;

	public function __construct(ConfigurationGuard $guard, bool $enabled, ContainerModel $model)
	{
		// Validated on first use: PHPStan builds extensions before the reflection provider knows the analysed paths.
		$this->guard = $guard;
		$this->enabled = $enabled;
		$this->model = $model;
	}

	public function getType(Expr $expr, Scope $scope): ?Type
	{
		if (
			!$this->enabled
			|| !$expr instanceof Variable
			|| !is_string($expr->name)
			|| NativeRead::isAsked($scope)
		) {
			return null;
		}

		$this->guard->validate();
		if (!$scope->isInAnonymousFunction()) {
			return null;
		}

		return $this->model->trackDependencies($scope, fn (): ?Type => $this->getTypeUntracked($expr, $scope));
	}

	private function getTypeUntracked(Variable $expr, Scope $scope): ?Type
	{
		$shape = $this->model->resolveEventCallbackFormShape($expr, $scope);
		if ($shape === null) {
			return null;
		}

		$param = $this->findClosureParam($expr, $scope);
		if ($param === null) {
			return null; // @codeCoverageIgnore resolveEventCallbackFormShape() found the closure first
		}

		$paramTypeName = $this->paramTypeName($param);
		if ($paramTypeName === null) {
			return null;
		}

		// onSuccess fires only on a valid form, so its values are the filled shape; onValidate/onError/onSubmit are not.
		$filled = (new ValidatedContext($this->model))->isFilledEventParam($expr, $scope);
		$paramTypeName = ltrim($paramTypeName, '\\');
		if (
			$paramTypeName === 'array'
			|| $paramTypeName === stdClass::class
			|| (new ObjectType(ArrayHash::class))->isSuperTypeOf(new ObjectType($paramTypeName))->yes()
		) {
			$shape = (new SubmitterContext($this->model))->shapeAt($shape, $expr, $scope);
		}

		if ($paramTypeName === 'array') {
			return FormValuesProjector::projectArray($shape, $filled);
		}

		if ($paramTypeName === ArrayHash::class || $paramTypeName === stdClass::class) {
			return FormValuesProjector::projectObject($shape, $paramTypeName, $filled);
		}

		// A custom ArrayHash subclass still behaves as the crate; a mapped DTO keeps its declared type, with the
		// form's shape for the reads of its properties.
		if ((new ObjectType(ArrayHash::class))->isSuperTypeOf(new ObjectType($paramTypeName))->yes()) {
			return FormValuesProjector::projectObject($shape, $paramTypeName, $filled);
		}

		$declared = new ObjectType($paramTypeName);

		return $declared->getClassReflection() !== null
			&& (new ObjectType(IComponent::class))->isSuperTypeOf($declared)->no()
			? new FormMappedValuesType($paramTypeName, $shape)
			: null;
	}

	private function findClosureParam(Variable $node, Scope $scope): ?Param
	{
		if (!$scope->isInClass() || $scope->getFunctionName() === null) {
			return null; // @codeCoverageIgnore resolveEventCallbackFormShape() found the closure first
		}

		$pair = $this->model->ownerAndEnclosing($scope);
		if ($pair === null) {
			return null; // @codeCoverageIgnore resolveEventCallbackFormShape() found the closure first
		}

		[, $enclosing] = $pair;

		$varName = $node->name;
		$position = $node->getStartFilePos();
		foreach ((new NodeFinder())->findInstanceOf($enclosing->getStmts() ?? [], Closure::class) as $closure) {
			if ($position >= 0 && ($closure->getStartFilePos() > $position || $closure->getEndFilePos() < $position)) {
				continue;
			}

			foreach ($closure->getParams() as $param) {
				if ($param->var instanceof Variable && $param->var->name === $varName) {
					foreach ((new NodeFinder())->findInstanceOf([$closure], Variable::class) as $v) {
						if ($v === $node) {
							return $param;
						}
					}
				}
			}
		}

		return null; // @codeCoverageIgnore resolveEventCallbackFormShape() found the closure first
	}

	private function paramTypeName(Param $param): ?string
	{
		if ($param->type instanceof Name) {
			return $param->type->toString();
		}

		if ($param->type instanceof NullableType && $param->type->type instanceof Name) {
			return $param->type->type->toString();
		}

		if ($param->type instanceof Identifier && $param->type->toString() === 'array') {
			return 'array';
		}

		return null;
	}

}
