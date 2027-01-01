<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use Nette\Forms\Form as NetteForm;
use OriPhpstan\Nette\Forms\Cache\FormShapeCache;
use OriPhpstan\Nette\Forms\Shape\FormShape;
use OriPhpstan\Nette\Forms\Shapes\FormShapes;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Bridge\ScriptUnit;
use OriPhpstan\Nette\Latte\Includes\ReachingRenderers;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\QuestionMemo;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Type\ObjectType;
use function array_diff_key;
use function array_keys;
use function ltrim;

/**
 * The forms a template's {form X} resolves to: per class rendering the template, itself or through a template including
 * it, the traced shape of the form component with the outside adds folded in.
 */
final class FormPairing
{

	private const KIND_FORM = 'form';

	private const KIND_NOT_FORM = 'notForm';

	private const KIND_UNRESOLVED = 'unresolved';

	private DiscoveryStore $store;

	private FormShapes $shapes;

	private FormShapeCache $cache;

	private ?ReachingRenderers $reaching;

	private QuestionMemo $memo;

	public function __construct(
		DiscoveryStore $store,
		FormShapes $shapes,
		FormShapeCache $cache,
		?OpenQuestions $questions = null,
		?ReachingRenderers $reaching = null
	)
	{
		$this->memo = new QuestionMemo($questions ?? new OpenQuestions());
		$this->store = $store;
		$this->shapes = $shapes;
		$this->cache = $cache;
		$this->reaching = $reaching;
	}

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	public function trackDependencies(DependencyTracker $tracker, callable $compute)
	{
		return $this->cache->trackDependencies($tracker, $compute);
	}

	/**
	 * @param bool $possible of the renderers only a tag computing its target may reach the template from, not of the others
	 * @return list<ResolvedForm> empty for no linked renderer, no renderer declaring the component, or none resolving it to a form
	 */
	public function formsFor(string $templateRelPath, string $formName, bool $possible = false): array
	{
		return $this->resolve($templateRelPath, $formName, $possible)['forms'];
	}

	/**
	 * Whether some linked renderer declares no such component or one of a class the analyser cannot place: then the
	 * resolved forms are a subset, and no name is proven absent from them.
	 */
	public function hasUnresolvedRenderer(string $templateRelPath, string $formName, bool $possible = false): bool
	{
		return $this->resolve($templateRelPath, $formName, $possible)['unresolved'] !== [];
	}

	/**
	 * @return list<string>
	 */
	public function unresolvedRenderers(string $templateRelPath, string $formName, bool $possible = false): array
	{
		return $this->resolve($templateRelPath, $formName, $possible)['unresolved'];
	}

	/**
	 * @return list<string> the linked renderer classes on which the component is provably not a form
	 */
	public function renderersWithoutForm(string $templateRelPath, string $formName, bool $possible = false): array
	{
		return $this->resolve($templateRelPath, $formName, $possible)['notForm'];
	}

	/**
	 * @return array{forms: list<ResolvedForm>, notForm: list<string>, unresolved: list<string>}
	 */
	private function resolve(string $templateRelPath, string $formName, bool $possible): array
	{
		// A rule asks for the same (template, form) once per reference.
		$recorder = $this->cache->recorder();
		$computed = false;
		[$resolved, $dependencies] = $this->memo->remember(
			"\0pairing\0" . $templateRelPath . "\0" . $formName . ($possible ? "\0possible" : ''),
			function () use ($recorder, $templateRelPath, $formName, $possible, &$computed): array {
				$computed = true;

				return $recorder->capture(fn (): array => $this->compute($templateRelPath, $formName, $possible));
			},
		);
		if (!$computed) {
			$recorder->replay($dependencies);
		}

		return $resolved;
	}

	/**
	 * @return array{forms: list<ResolvedForm>, notForm: list<string>, unresolved: list<string>}
	 */
	private function compute(string $templateRelPath, string $formName, bool $possible): array
	{
		$classes = [];
		$including = $this->reaching === null
			? ['certain' => [], 'unknown' => [], 'possible' => []]
			: $this->reaching->includingRenderers($templateRelPath);
		$own = [];
		foreach ($this->store->recordsForTemplate($templateRelPath) as $record) {
			$own[$record['class']] = true;
		}

		foreach ($including[$possible ? 'possible' : 'certain'] as $class) {
			$classes[$class] = true;
		}

		if ($possible) {
			$classes = array_diff_key($classes, $own);
			$including['unknown'] = [];
		} else {
			$classes = $own + $classes;
		}

		$forms = [];
		$notForm = [];
		$unresolved = [];
		foreach ($including['unknown'] as $class) {
			if (!isset($classes[$class])) {
				$unresolved[] = $class;
			}
		}

		foreach (array_keys($classes) as $class) {
			$shape = ScriptUnit::is($class) ? null : $this->componentShape($class, $formName);
			$kind = $shape === null ? self::KIND_UNRESOLVED : self::classify($shape);
			if ($shape === null || $kind === self::KIND_UNRESOLVED) {
				$unresolved[] = $class;

				continue;
			}

			if ($kind === self::KIND_NOT_FORM) {
				$notForm[] = $class;

				continue;
			}

			$forms[] = new ResolvedForm($class, $formName, $shape);
		}

		return ['forms' => $forms, 'notForm' => $notForm, 'unresolved' => $unresolved];
	}

	private function componentShape(string $class, string $formName): ?FormShape
	{
		$answer = $this->shapes->shapeOf($class, $formName);
		$this->cache->recorder()->replay($answer->getDependencies());
		if ($answer->getShape() !== null) {
			return $answer->getShape();
		}

		$control = $this->shapes->controlOf($class, $formName);
		$this->cache->recorder()->replay($control->getDependencies());

		return $control->getShape();
	}

	/**
	 * @return self::KIND_* not a form only for a definite no: a component typed Container may be a Form at runtime, and an unplaceable class is unresolved
	 */
	private static function classify(FormShape $shape): string
	{
		$className = $shape->getClassName();
		if ($className === null) {
			return self::KIND_UNRESOLVED;
		}

		$form = new ObjectType(NetteForm::class);
		$isForm = $form->isSuperTypeOf(new ObjectType(ltrim($className, '\\')));

		if ($isForm->yes()) {
			return self::KIND_FORM;
		}

		return $isForm->no() ? self::KIND_NOT_FORM : self::KIND_UNRESOLVED;
	}

}
