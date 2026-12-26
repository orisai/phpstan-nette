<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Tracing;

use Nette\Forms\Container;
use OriPhpstan\Nette\Forms\Index\RegistrationIndex;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Support\AheadAnswers;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\TypeCombinator;
use function explode;
use function ucfirst;

/**
 * The forms component factories return: an abstract class's, which joins its subclasses', before the units, the others
 * after them.
 */
final class FactoryFormsAhead implements AheadAnswers
{

	private bool $enabled;

	private RegistrationIndex $index;

	private FormShapes $shapes;

	private ReflectionProvider $reflectionProvider;

	public function __construct(
		bool $enabled,
		RegistrationIndex $index,
		FormShapes $shapes,
		ReflectionProvider $reflectionProvider
	)
	{
		$this->enabled = $enabled;
		$this->index = $index;
		$this->shapes = $shapes;
		$this->reflectionProvider = $reflectionProvider;
	}

	public function questions(): array
	{
		return $this->formsOf(true);
	}

	public function lateQuestions(): array
	{
		return $this->formsOf(false);
	}

	public function settle(string $question): void
	{
		[$className, $component] = explode("\0", $question, 2);
		$class = $this->reflectionProvider->hasClass($className)
			? $this->reflectionProvider->getClass($className)
			: null;
		$factory = 'createComponent' . ucfirst($component);
		if ($class === null || !$class->hasNativeMethod($factory)) {
			return;
		}

		$returned = TypeCombinator::removeNull(
			$class->getNativeMethod($factory)->getVariants()[0]->getReturnType(),
		)->getObjectClassReflections();
		if ($returned !== [] && $returned[0]->is(Container::class)) {
			$this->shapes->shapeOf($className, $component);
		}
	}

	/**
	 * @return list<string>
	 */
	private function formsOf(bool $abstract): array
	{
		$forms = [];
		foreach ($this->enabled ? $this->index->componentFactories() : [] as $component => $classes) {
			foreach ($classes as $class => $isAbstract) {
				if ($isAbstract === $abstract) {
					$forms[] = $class . "\0" . $component;
				}
			}
		}

		return $forms;
	}

}
