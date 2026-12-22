<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\Forms\Container as NetteContainer;
use Nette\Utils\ArrayHash;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Support\MappedTypeDefault;
use OriPhpstan\Nette\Forms\Type\FormMappedValuesType;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use OriPhpstan\Nette\Forms\Type\FormValuesProjector;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\ArrayType;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use function count;
use function ltrim;

final class FormGetValuesDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{

	private const ARRAY = 'array';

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

	public function getClass(): string
	{
		return NetteContainer::class;
	}

	public function isMethodSupported(MethodReflection $methodReflection): bool
	{
		$this->guard->validate();

		$name = $methodReflection->getName();

		// getValues() delegates to getUntrustedValues() and getUnsafeValues() is its deprecated alias: one data shape.
		return $name === 'getValues'
		|| $name === 'getUntrustedValues'
		|| $name === 'getUnsafeValues';
	}

	public function getTypeFromMethodCall(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		return $this->model->trackDependencies(
			$scope,
			fn (): ?Type => $this->getTypeFromMethodCallUntracked($methodReflection, $methodCall, $scope),
		);
	}

	private function getTypeFromMethodCallUntracked(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		if (!$this->enabled) {
			return null;
		}

		$returnKind = $this->returnKind($methodCall, $scope);
		$receiverType = $scope->getType($methodCall->var);
		$filled = (new ValidatedContext($this->model))->isFilledGetValues(
			$receiverType instanceof FormShapeType ? $receiverType : null,
			$methodCall,
			$scope,
		);

		if ($returnKind === self::ARRAY) {
			$shape = $this->model->resolveFormShapeFromExpression($methodCall->var, $scope);
			$shape = $shape === null
				? null
				: (new SubmitterContext($this->model))->shapeAt(
					$shape,
					$methodCall,
					$scope,
				);

			return $shape === null
			? new ArrayType(new StringType(), new MixedType())
			: FormValuesProjector::projectArray($shape, $filled);
		}

		if (!FormValuesProjector::isUniversalCrate($returnKind)) {
			// A mapped type: phpstan-nette's getValues() extension is disabled, so the class type is supplied here, with the
			// form's shape for the reads of its properties.
			$shape = $this->model->resolveFormShapeFromExpression($methodCall->var, $scope);

			return $shape === null
				? new ObjectType($returnKind)
				: new FormMappedValuesType($returnKind, $shape);
		}

		$shape = $this->model->resolveFormShapeFromExpression($methodCall->var, $scope);
		$shape = $shape === null ? null : (new SubmitterContext($this->model))->shapeAt($shape, $methodCall, $scope);

		$args = $methodCall->getArgs();
		$nullGiven = count($args) === 1 && $scope->getType($args[0]->value)->isNull()->yes();
		if (
			$shape !== null
			&& ($args === [] || $nullGiven)
			&& MappedTypeDefault::applies($methodReflection, $nullGiven)
		) {
			return FormValuesProjector::mapped(
				$shape,
				static fn (string $class): Type => new FormMappedValuesType($class, $shape),
				static fn (): Type => FormValuesProjector::projectObject($shape, $returnKind, $filled),
			);
		}

		// phpstan-nette's getValues() extension is disabled, so a form with no shape gets its plain crate result here.
		return $shape === null
		? new ObjectType($returnKind)
		: FormValuesProjector::projectObject($shape, $returnKind, $filled);
	}

	/**
	 * The container requested.
	 *
	 * @return string self::ARRAY for the array form, otherwise the class of the object form (an ArrayHash or stdClass crate, or a mapped DTO)
	 */
	private function returnKind(MethodCall $methodCall, Scope $scope): string
	{
		$args = $methodCall->getArgs();
		if (count($args) === 0) {
			return ArrayHash::class;
		}

		$argType = $scope->getType($args[0]->value);
		if ($argType->isTrue()->yes()) {
			return self::ARRAY;
		}

		foreach ($argType->getConstantStrings() as $constantString) {
			if ($constantString->getValue() === self::ARRAY) {
				return self::ARRAY;
			}
		}

		foreach ($argType->getClassStringObjectType()->getObjectClassNames() as $className) {
			return ltrim($className, '\\');
		}

		return ArrayHash::class;
	}

}
