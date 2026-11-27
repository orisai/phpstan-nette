<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Parity;

use Nette\ComponentModel\IContainer;
use Nette\Forms\Container;
use OriPhpstan\Nette\Forms\Index\IndexShapeResolver;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Forms\Shapes\ShapePrecision;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_slice;
use function array_unshift;
use function count;
use function implode;
use function str_replace;
use function ucfirst;

/**
 * Reports, for every literal read of a form under a component that is no form (`$this['control']['form']`, `path$`) and
 * of a component of a receiver typed as a component holder class that is no form (`$owner['form']`, a parameter, a
 * property, a call's result, `receiver$`), the shape the old engine gives against the traced one, for
 * FormShapeParityTest.
 *
 * @implements Rule<ArrayDimFetch>
 */
final class ReceiverFormParityRule implements Rule
{

	private IndexShapeResolver $old;

	private FormShapes $traced;

	private ShapePrecision $precision;

	private ReflectionProvider $reflectionProvider;

	public function __construct(IndexShapeResolver $old, FormShapes $traced, ReflectionProvider $reflectionProvider)
	{
		$this->old = $old;
		$this->traced = $traced;
		$this->precision = new ShapePrecision($reflectionProvider);
		$this->reflectionProvider = $reflectionProvider;
	}

	public function getNodeType(): string
	{
		return ArrayDimFetch::class;
	}

	public function processNode(Node $node, Scope $scope): array
	{
		if (!$node->dim instanceof String_) {
			return [];
		}

		$this->old->bindScope($scope);
		$name = $node->dim->value;
		$receiver = $node->var;
		$path = [$name];
		$root = $receiver;
		while ($root instanceof ArrayDimFetch && $root->dim instanceof String_) {
			array_unshift($path, $root->dim->value);
			$root = $root->var;
		}

		if ($root instanceof Variable && $root->name === 'this' && count($path) === 1 && $scope->isInClass()) {
			return $this->holderLine($scope->getClassReflection(), $name, $node->getStartLine());
		}

		if ($root instanceof Variable && $root->name === 'this' && count($path) >= 2 && $scope->isInClass()) {
			$owner = $scope->getClassReflection();
			$holder = $owner->getName();
			foreach (array_slice($path, 0, -1) as $segment) {
				$holder = $holder === null ? null : $this->declaredHolder($holder, $segment);
			}

			if ($holder === null) {
				return [];
			}

			return $this->line(
				'path$' . implode('-', $path),
				$this->old->classComponentShape($holder, $name),
				$this->traced->shapeOf($owner->getName(), implode('-', $path))->getShape(),
				$node->getStartLine(),
			);
		}

		if ($receiver instanceof Variable && $receiver->name === 'this' || $receiver instanceof ArrayDimFetch) {
			return [];
		}

		$classes = $scope->getType($receiver)->getObjectClassReflections();
		if (count($classes) !== 1 || !self::holder($classes[0])) {
			return [];
		}

		return $this->line(
			'receiver$' . $name,
			$this->old->classComponentShape($classes[0]->getName(), $name),
			$this->traced->shapeOf($classes[0]->getName(), $name)->getShape(),
			$node->getStartLine(),
		);
	}

	// The class of a component that is no form (`$this['control']`), which a read below it hops through.

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function holderLine(ClassReflection $owner, string $name, int $line): array
	{
		if ($this->declaredHolder($owner->getName(), $name) === null) {
			return [];
		}

		$oldShape = $this->old->classComponentShape($owner->getName(), $name);
		$old = $oldShape === null ? null : $oldShape->getClassName();
		$newShape = $this->traced->shapeOf($owner->getName(), $name)->getShape();
		$new = $newShape === null ? null : $newShape->getClassName();
		if ($old === null && $new === null) {
			return [];
		}

		$verdict = $old === null
			? ShapePrecision::TRACED
			: ($new === null ? ShapePrecision::INDEXED : (
				$new === $old ? ShapePrecision::EQUAL : (
					$this->precision->classAtLeastAsPrecise(
						$new,
						$old,
					) ? ShapePrecision::TRACED : ShapePrecision::INDEXED
				)
			));

		return [
			RuleErrorBuilder::message(
				FormShapeParityRule::PREFIX . '|holder$' . $name . '|-|' . $verdict . '|'
					. ($old === null ? '-' : ParityShapes::describe(FormShape::empty($old))) . '|'
					. ($new === null ? '-' : ParityShapes::describe(FormShape::empty($new))),
			)->identifier('tests.formParity')->line($line)->build(),
		];
	}

	private function declaredHolder(string $owner, string $component): ?string
	{
		$factory = 'createComponent' . ucfirst($component);
		if (
			!$this->reflectionProvider->hasClass($owner)
			|| !$this->reflectionProvider->getClass($owner)->hasNativeMethod($factory)
		) {
			return null;
		}

		$classes = $this->reflectionProvider->getClass($owner)->getNativeMethod($factory)->getVariants()[0]
			->getReturnType()->getObjectClassReflections();

		return count($classes) === 1 && self::holder($classes[0]) ? $classes[0]->getName() : null;
	}

	private static function holder(ClassReflection $class): bool
	{
		return $class->is(IContainer::class) && !$class->is(Container::class);
	}

	/**
	 * @return list<IdentifierRuleError>
	 */
	private function line(string $kind, ?FormShape $old, ?FormShape $new, int $line): array
	{
		if (!$this->isForm($old) && !$this->isForm($new)) {
			return [];
		}

		$verdict = $old === null
			? ShapePrecision::TRACED
			: ($new === null ? ShapePrecision::INDEXED : $this->precision->compare($new, $old));

		return [
			RuleErrorBuilder::message(
				FormShapeParityRule::PREFIX . '|' . $kind . '|-|' . $verdict . '|' . self::described($old) . '|'
					. self::described($new),
			)->identifier('tests.formParity')->line($line)->build(),
		];
	}

	private function isForm(?FormShape $shape): bool
	{
		$class = $shape === null ? null : $shape->getClassName();

		return $class !== null
			&& $this->reflectionProvider->hasClass($class)
			&& $this->reflectionProvider->getClass($class)->is(Container::class);
	}

	private static function described(?FormShape $shape): string
	{
		return $shape === null ? '-' : str_replace('|', '¦', ParityShapes::describe($shape));
	}

}
