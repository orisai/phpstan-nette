<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Component;

use Nette\Forms\Form;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Type\FormShapeType;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;

/**
 * Form::getRenderer() of a form whose shape knows its renderer: the renderer setRenderer() set, the default one where
 * none was set.
 */
final class FormGetRendererDynamicReturnTypeExtension implements DynamicMethodReturnTypeExtension
{

	private ConfigurationGuard $guard;

	private bool $enabled;

	public function __construct(ConfigurationGuard $guard, bool $enabled)
	{
		// Validated on first use: PHPStan builds extensions before the reflection provider knows the analysed paths.
		$this->guard = $guard;
		$this->enabled = $enabled;
	}

	public function getClass(): string
	{
		return Form::class;
	}

	public function isMethodSupported(MethodReflection $methodReflection): bool
	{
		$this->guard->validate();

		return $this->enabled && $methodReflection->getName() === 'getRenderer';
	}

	public function getTypeFromMethodCall(
		MethodReflection $methodReflection,
		MethodCall $methodCall,
		Scope $scope
	): ?Type
	{
		$receiver = $scope->getType($methodCall->var);
		$renderers = [];
		foreach ($receiver instanceof UnionType ? $receiver->getTypes() : [$receiver] as $form) {
			if (!$form instanceof FormShapeType) {
				return null;
			}

			$class = $form->getClassReflection();
			$renderer = $form->getFormShape()->getRenderer();
			if (
				$renderer === null
				|| $class === null
				|| $class->getNativeMethod('getRenderer')->getDeclaringClass()->getName() !== Form::class
			) {
				return null;
			}

			$renderers[] = $renderer;
		}

		return TypeCombinator::union(...$renderers);
	}

}
