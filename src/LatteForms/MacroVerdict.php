<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Forms\Shape\ShapeOrigin;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use function array_key_first;
use function array_keys;
use function array_reverse;
use function array_unique;
use function array_values;
use function count;
use function in_array;
use function ltrim;
use function sort;
use const SORT_STRING;

/**
 * The verdict on one reference of a form macro, for LatteFormsRule's finding and the field macros' error type alike;
 * possibly() answers what the resolved forms contradict where no certain verdict holds.
 *
 * @phpstan-type Mismatch array{kind: MacroSuitability::MISMATCH_*, classes: list<string>, renderers: list<string>, similarOwnChild: string|null}
 * @phpstan-type Evidence array{renderers: list<string>, present: list<string>, lacking: list<string>, open: array<string, list<string>>, unknown: list<string>, unfit: list<string>, unresolved: list<string>}
 */
final class MacroVerdict
{

	public const ABSENT = 'absent';

	public const MISMATCH = 'mismatch';

	public const POSSIBLY_ABSENT = 'possiblyAbsent';

	public const POSSIBLY_MISMATCH = 'possiblyMismatch';

	private MacroSuitability $suitability;

	public function __construct(MacroSuitability $suitability)
	{
		$this->suitability = $suitability;
	}

	/**
	 * What the form says of the reference, with what the checks around it and the reads before it prove.
	 *
	 * @return array{string, int|null, list<string>} as of ResolvedForm::walk()
	 */
	public function walk(ResolvedForm $form, ControlReference $reference, bool $rowsProven): array
	{
		return $form->walk(
			$reference->getContainerPath(),
			(string) $reference->getName(),
			$rowsProven,
			$reference->getProofsAndPassed(),
			$this->suitability,
		);
	}

	/**
	 * @return array{ShapeOrigin, string, string|null, bool}|null as of ResolvedForm::partlyHeld()
	 */
	public function partlyHeld(ResolvedForm $form, ControlReference $reference): ?array
	{
		return $form->partlyHeld(
			$reference->getContainerPath(),
			(string) $reference->getName(),
			$reference->getProofsAndPassed(),
			$this->suitability,
		);
	}

	/**
	 * The certain verdict; none for an argument that is no name pattern, a guarded reference, a proven absent name, or a name absent only
	 * from forms open for outside adds, judged at the end of the run.
	 *
	 * @param list<ResolvedForm> $forms
	 * @return array{self::ABSENT, list<string>}|array{self::MISMATCH, array{kind: MacroSuitability::MISMATCH_*, classes: list<string>, renderers: list<string>, similarOwnChild: string|null}}|null
	 */
	public function of(array $forms, ControlReference $reference, bool $rowsProven): ?array
	{
		$name = $reference->getName();
		if ($name === null || $reference->isGuarded()) {
			return null;
		}

		$absence = AbsenceJoin::of($forms, $reference->getContainerPath(), $name, $rowsProven);
		if ($absence !== null) {
			return $absence[1] === [] && !$reference->isProven() ? [self::ABSENT, $absence[0]] : null;
		}

		$mismatch = $this->mismatchAcross($forms, $reference, $name, $rowsProven);

		return $mismatch === null ? null : [self::MISMATCH, $mismatch];
	}

	/**
	 * The override of offsetGet() that keeps the reference from being checked: of the container it is read from, of one
	 * above it or of the renderer, on a form not known to hold a component fitting the macro.
	 *
	 * @param list<ResolvedForm> $forms
	 * @param list<string> $unresolved the renderers whose form the pairing did not resolve
	 * @return array{string, string, bool, bool}|null the class the component is read from, the override, whether it gave that object
	 *   and whether only a renderer extending another one of the template has it
	 */
	public function overrideOf(
		array $forms,
		ControlReference $reference,
		bool $rowsProven,
		array $unresolved = []
	): ?array
	{
		$name = (string) $reference->getName();
		$renderers = $unresolved;
		foreach ($forms as $form) {
			$renderers[] = ltrim($form->getRendererClass(), '\\');
		}

		$ofSubclass = null;
		foreach ($forms as $form) {
			$containerPath = $reference->getContainerPath();
			$walk = $this->walk($form, $reference, $rowsProven);
			if ($walk[0] === ResolvedForm::LOOKUP_PRESENT) {
				$identity = $form->identify($containerPath, $name, $rowsProven, true);
				if ($identity === null || $this->suitability->mismatch($reference->getKind(), $identity) === null) {
					continue;
				}
			}

			$classes = $form->containerClasses($containerPath);
			$class = ltrim((string) $classes[count($classes) - 1], '\\');
			$given = false;
			foreach (array_reverse($classes) as $reader) {
				$method = $this->suitability->overrideOf($reader);
				if ($method !== null) {
					return [$class, $method, $given, false];
				}

				$given = true;
			}

			$method = $this->suitability->overrideOf($form->getRendererClass());
			if ($method === null) {
				continue;
			}

			if (($this->suitability->overrideOfAny($renderers)[1] ?? false) === false) {
				return [$class, $method, true, false];
			}

			$ofSubclass ??= [$class, $method, true, true];
		}

		return $ofSubclass;
	}

	/**
	 * The renderers of the template whose form the pairing did not resolve make no certain verdict of the others'.
	 *
	 * @param list<ResolvedForm> $forms
	 * @param list<string> $unresolved
	 * @param bool $atEnd whether the end of the run judges what only the adds of other code decide
	 * @return list<array{self::POSSIBLY_ABSENT, Evidence}|array{self::POSSIBLY_MISMATCH, Evidence, Mismatch}>
	 */
	public function possibly(
		array $forms,
		array $unresolved,
		ControlReference $reference,
		bool $rowsProven,
		bool $atEnd = true
	): array
	{
		$name = $reference->getName();
		if ($name === null || $reference->isGuarded() || $forms === []) {
			return [];
		}

		$containerPath = $reference->getContainerPath();
		$owners = ResolvedForm::owners($forms);
		$walks = [];
		$judged = [];
		$renderers = $unresolved;
		foreach ($forms as $at => $form) {
			$renderers[] = $form->getRendererClass();
			$walk = $this->walk($form, $reference, $rowsProven);
			if (ResolvedForm::leavesAt($walk, $containerPath)) {
				if ($walk[0] === ResolvedForm::WALK_OPEN) {
					$walks[$at] = [$owners[$at], $walk];
				}

				continue;
			}

			$walks[$at] = [$owners[$at], $walk];
			$judged[$at] = $form;
		}

		if ($judged === []) {
			return [];
		}

		$renderers = self::sorted($renderers);

		$absent = [];
		if (
			!$reference->isProven()
			&& !$reference->isPassed()
			&& (
				$unresolved !== []
				|| !$atEnd
				|| AbsenceJoin::of($forms, $containerPath, $name, $rowsProven) === null
			)
		) {
			$evidence = self::evidence($walks, $unresolved, []);
			if (
				$evidence !== null
				&& ($evidence['present'] === []
					? $evidence['open'] !== [] || $unresolved !== []
					: $evidence['lacking'] !== [] || (!$atEnd && $evidence['open'] !== []))
			) {
				$evidence['renderers'] = $renderers;
				$absent[] = [self::POSSIBLY_ABSENT, $evidence];
			}
		}

		if ($unresolved === [] && $this->mismatchAcross($forms, $reference, $name, $rowsProven) !== null) {
			return $absent;
		}

		// A component of the wrong kind on some forms and missing on others is one finding, the mismatch, its tip naming
		// the forms lacking it.
		$possibly = [];

		$byKind = [];
		$fitting = [];
		foreach ($judged as $at => $form) {
			$identity = $form->identify($containerPath, $name, $rowsProven, true);
			$verdict = $identity === null ? null : $this->suitability->mismatch($reference->getKind(), $identity);
			if ($identity === null || $verdict === null) {
				if ($identity !== null) {
					$fitting[] = $at;
				}

				continue;
			}

			$byKind[$verdict]['renderers'][$at] = $owners[$at];
			$byKind[$verdict]['similar'][(string) $identity->getSimilarOwnChild()] = true;
			foreach ($identity->getClasses() ?? [] as $class) {
				$byKind[$verdict]['classes'][$class] = true;
			}
		}

		foreach ($byKind as $kind => $found) {
			$others = [];
			$unfit = [];
			foreach ($byKind as $otherKind => $other) {
				$unfit += $otherKind === $kind ? [] : $other['renderers'];
			}

			foreach ($walks as $at => $walk) {
				if (!isset($found['renderers'][$at]) && !isset($unfit[$at])) {
					$others[$at] = $walk;
				}
			}

			$evidence = self::evidence($others, $unresolved, $fitting, true);
			if ($evidence === null) {
				continue;
			}

			// A decimal name is an int key.
			// @phpstan-ignore cast.useless
			$similarOwnChild = count($found['similar']) === 1 ? (string) array_key_first($found['similar']) : '';
			$evidence['unfit'] = array_values(array_unique($unfit));
			$evidence['renderers'] = $renderers;
			$possibly[] = [self::POSSIBLY_MISMATCH, $evidence, [
				'kind' => $kind,
				'classes' => array_keys($found['classes'] ?? []),
				'renderers' => array_values(array_unique($found['renderers'])),
				'similarOwnChild' => $similarOwnChild === '' ? null : $similarOwnChild,
			]];
		}

		return $possibly === [] ? $absent : $possibly;
	}

	/**
	 * What the walks of a name say on each form: where it is, where it provably is not, both where it is on some paths,
	 * and the forms open for it with their reasons.
	 *
	 * @param array<int, array{string, array{string, int|null, list<string>}}> $walks the renderer as tips name it and the walk of each form
	 * @param list<string> $unresolved
	 * @param list<int> $fitting
	 * @return Evidence|null null where a walk has no answer, unless only the kind is asked ($kinds)
	 */
	private static function evidence(array $walks, array $unresolved, array $fitting, bool $kinds = false): ?array
	{
		$evidence = [
			'renderers' => [],
			'present' => [],
			'lacking' => [],
			'open' => [],
			'unknown' => [],
			'unfit' => [],
			'unresolved' => $unresolved,
		];
		foreach ($walks as $at => [$renderer, [$status, , $reasons]]) {
			if ($status === ResolvedForm::WALK_PARTLY && !$kinds) {
				$evidence['present'][] = $renderer;
				$evidence['lacking'][] = $renderer;
			} elseif ($status === ResolvedForm::LOOKUP_ABSENT) {
				$evidence['lacking'][] = $renderer;
			} elseif ($status === ResolvedForm::WALK_OPEN) {
				$evidence['open'][$renderer] = array_values(
					array_unique([...($evidence['open'][$renderer] ?? []), ...$reasons]),
				);
			} elseif ($kinds) {
				$evidence[in_array($at, $fitting, true) ? 'present' : 'unknown'][] = $renderer;
			} elseif ($status === ResolvedForm::LOOKUP_PRESENT) {
				$evidence['present'][] = $renderer;
			} else {
				return null;
			}
		}

		foreach (['present', 'lacking', 'unknown'] as $list) {
			$evidence[$list] = array_values(array_unique($evidence[$list]));
		}

		return $evidence;
	}

	/**
	 * @param list<string> $classes
	 * @return list<string>
	 */
	private static function sorted(array $classes): array
	{
		$classes = array_values(array_unique($classes));
		sort($classes, SORT_STRING);

		return $classes;
	}

	/**
	 * The mismatch of the name, the same on every linked renderer's form.
	 *
	 * @param list<ResolvedForm> $forms
	 * @return array{kind: MacroSuitability::MISMATCH_*, classes: list<string>, renderers: list<string>, similarOwnChild: string|null}|null
	 */
	private function mismatchAcross(array $forms, ControlReference $reference, string $name, bool $rowsProven): ?array
	{
		$kind = null;
		$classes = [];
		$renderers = [];
		$similar = [];

		foreach ($forms as $form) {
			$walk = $form->walk($reference->getContainerPath(), $name, $rowsProven);
			if (
				ResolvedForm::leavesAt(
					$walk,
					$reference->getContainerPath(),
				)
				&& $walk[0] === ResolvedForm::LOOKUP_ABSENT
			) {
				$renderers[] = $form->getRendererClass();

				continue;
			}

			$identity = $form->identify($reference->getContainerPath(), $name, $rowsProven, true);
			if ($identity === null) {
				return null;
			}

			$verdict = $this->suitability->mismatch($reference->getKind(), $identity);
			if ($verdict === null || ($kind !== null && $kind !== $verdict)) {
				return null;
			}

			$kind = $verdict;
			$similar[(string) $identity->getSimilarOwnChild()] = true;
			foreach ($identity->getClasses() ?? [] as $class) {
				$classes[$class] = true;
			}

			$renderers[] = $form->getRendererClass();
		}

		if ($kind === null) {
			return null;
		}

		// A decimal name is an int key.
		// @phpstan-ignore cast.useless
		$similarOwnChild = count($similar) === 1 ? (string) array_key_first($similar) : '';

		return [
			'kind' => $kind,
			'classes' => array_keys($classes),
			'renderers' => array_values(array_unique($renderers)),
			'similarOwnChild' => $similarOwnChild === '' ? null : $similarOwnChild,
		];
	}

}
