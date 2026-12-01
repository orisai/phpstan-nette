<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Latte\Forms\ControlReference;
use function array_key_first;
use function array_keys;
use function count;

// LatteFormsRule's verdict on one reference of a form macro, and the field macros' error type from the same verdict
// (FormMacroTypeResolver): a certain finding and an error type never stand without each other.
final class MacroVerdict
{

	public const ABSENT = 'absent';

	public const MISMATCH = 'mismatch';

	private MacroSuitability $suitability;

	public function __construct(MacroSuitability $suitability)
	{
		$this->suitability = $suitability;
	}

	/**
	 * An argument that is no name pattern names nothing, and an existence-checked reference is the author's own
	 * declaration that presence is conditional (offsetExists throws for nobody) - the same exemption the Forms
	 * extension's own does-not-exist rule makes for isset() in PHP. A name absent from forms open only for outside
	 * adds is judged by the adds of every file at the end of the run (PendingFormMacroRule), so no verdict here.
	 * Absence and mismatch are mutually exclusive by construction - a name reported absent resolves to no component
	 * on any form - so the two never double-report the same line.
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
			return $absence[1] === [] ? [self::ABSENT, $absence[0]] : null;
		}

		$mismatch = $this->mismatchAcross($forms, $reference, $name, $rowsProven);

		return $mismatch === null ? null : [self::MISMATCH, $mismatch];
	}

	// The same multi-renderer join one question further in, and it declines for one more reason than
	// absence does: a mismatch must be the SAME mismatch on every linked renderer's form. A name that
	// is a container on one and a control on another is a shared partial whose two paths disagree,
	// which is the analysis being unable to tell a bug from a legitimate pattern - exactly what a
	// single PRESENT means for absence.

	/**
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
			$identity = $form->identify($reference->getContainerPath(), $name, $rowsProven);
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
			'renderers' => $renderers,
			'similarOwnChild' => $similarOwnChild === '' ? null : $similarOwnChild,
		];
	}

}
