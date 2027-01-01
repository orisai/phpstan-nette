<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use Nette\ComponentModel\Container as ComponentModelContainer;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\Button;
use Nette\Forms\Controls\HiddenField;
use OriPhpstan\Nette\Component\Model\ContainerLazyRead;
use OriPhpstan\Nette\Component\Tree\OffsetGetOverride;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ObjectType;
use function ltrim;

/**
 * Whether the macro naming a component is one the component can answer: a control macro on a container, a
 * {formContainer} on a control or a {label} on a control rendering none is a mismatch.
 */
final class MacroSuitability
{

	public const MISMATCH_CONTAINER_AS_CONTROL = 'containerAsControl';

	public const MISMATCH_CONTROL_AS_CONTAINER = 'controlAsContainer';

	public const MISMATCH_NO_LABEL = 'noLabel';

	private const LABEL_METHOD = 'getLabel';

	private const LABEL_PART_METHOD = 'getLabelPart';

	private ReflectionProvider $reflectionProvider;

	public function __construct(ReflectionProvider $reflectionProvider)
	{
		$this->reflectionProvider = $reflectionProvider;
	}

	/**
	 * @return self::MISMATCH_*|null
	 */
	public function mismatch(ControlReference $reference, ComponentIdentity $identity): ?string
	{
		$referenceKind = $reference->getKind();
		$isContainer = $identity->getKind() === ComponentIdentity::KIND_CONTAINER;

		if ($referenceKind === ControlReference::KIND_CONTAINER) {
			return !$isContainer && $this->everyClassIsDefinitelyNoContainer($identity)
				? self::MISMATCH_CONTROL_AS_CONTAINER
				: null;
		}

		if ($isContainer) {
			return self::MISMATCH_CONTAINER_AS_CONTROL;
		}

		return ($referenceKind === ControlReference::KIND_LABEL || $reference->isOfLabel())
			&& $this->everyClassRendersNoLabel($identity, $reference->isOfLabel())
			? self::MISMATCH_NO_LABEL
			: null;
	}

	/**
	 * The override of the component model's offsetGet() (`Class::offsetGet()`) an object of the class gives a component
	 * a macro names by.
	 */
	public function overrideOf(?string $class): ?string
	{
		$class = $class === null ? '' : ltrim($class, '\\');

		return $this->reflectionProvider->hasClass($class)
			? OffsetGetOverride::of($this->reflectionProvider->getClass($class))
			: null;
	}

	/** Whether reading a row a replicator of the class lacks may create it, as of a class not known. */
	public function createsRows(?string $replicatorClass): bool
	{
		$class = $replicatorClass === null ? '' : ltrim($replicatorClass, '\\');

		return !$this->reflectionProvider->hasClass($class)
			|| ContainerLazyRead::isCreationOverridden(
				$this->reflectionProvider->getClass($class)->getNativeReflection(),
			);
	}

	/**
	 * The override by which the renderers of a template give it their components.
	 *
	 * @param list<string> $renderers
	 * @return array{string, bool}|null as of OffsetGetOverride::ofAny()
	 */
	public function overrideOfAny(array $renderers): ?array
	{
		$classes = [];
		foreach ($renderers as $renderer) {
			if ($this->reflectionProvider->hasClass($renderer)) {
				$classes[] = $this->reflectionProvider->getClass($renderer);
			}
		}

		return OffsetGetOverride::ofAny($classes);
	}

	/** Whether every recorded class is definitely no container; the runtime class may be narrower, so a maybe is not. */
	private function everyClassIsDefinitelyNoContainer(ComponentIdentity $identity): bool
	{
		$classes = $identity->getClasses();
		if ($classes === null || $classes === []) {
			return false;
		}

		$container = new ObjectType(ComponentModelContainer::class);
		foreach ($classes as $class) {
			if (!$container->isSuperTypeOf(new ObjectType(ltrim($class, '\\')))->no()) {
				return false;
			}
		}

		return true;
	}

	private function everyClassRendersNoLabel(ComponentIdentity $identity, bool $ofLabel): bool
	{
		$classes = $identity->getClasses();
		if ($classes === null || $classes === []) {
			return false;
		}

		foreach ($classes as $class) {
			if (!$this->rendersNoLabel(ltrim($class, '\\'), $ofLabel)) {
				return false;
			}
		}

		return true;
	}

	private function rendersNoLabel(string $class, bool $ofLabel): bool
	{
		if (!$this->reflectionProvider->hasClass($class)) {
			return false;
		}

		$reflection = $this->reflectionProvider->getClass($class);
		if ($ofLabel && self::declaring($reflection, self::LABEL_PART_METHOD) !== BaseControl::class) {
			return false;
		}

		$declaring = self::declaring($reflection, self::LABEL_METHOD);

		return $declaring === Button::class || $declaring === HiddenField::class;
	}

	private static function declaring(ClassReflection $class, string $method): ?string
	{
		return $class->hasNativeMethod($method)
			? $class->getNativeMethod($method)->getDeclaringClass()->getName()
			: null;
	}

}
