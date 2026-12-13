<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

// The multi-renderer join of absence. Null means no certain verdict, and the ways of getting there are kept apart on
// purpose: PRESENT anywhere is the shared-partial pattern (design §2's owner decision), while UNRESOLVED anywhere is the
// certainty gate refusing to answer - a renderer whose name set the analyser could not enumerate may well declare this
// very name. A form the reference's own {formContainer} chain already leaves is the container reference's finding, not
// this one's (ResolvedForm::leavesAt()): left provably, it is not asked; left possibly, it blocks; no form left to ask
// is null too.
// A form open only for what first-party code outside its builder may add (ResolvedForm::unresolvedOnlyOutside()) is a
// question to the adds of every file, judged at the end of the run (FormMacroPendingJudgement): the name is absent from
// such a form when nothing may add it there. The answer: the renderers of every form, and per form open only for outside
// adds its renderer, the path of the name on the renderer and the form's class.
final class AbsenceJoin
{

	/**
	 * @param list<ResolvedForm> $forms
	 * @param list<string> $containerPath
	 * @return array{list<string>, list<array{string, string, string}>}|null
	 */
	public static function of(array $forms, array $containerPath, string $name, bool $rowsProven): ?array
	{
		$renderers = [];
		$questions = [];
		$judged = false;
		foreach ($forms as $form) {
			$walk = $form->walk($containerPath, $name, $rowsProven);
			$verdict = $walk[0];

			if ($verdict === ResolvedForm::LOOKUP_PRESENT) {
				return null;
			}

			if (ResolvedForm::leavesAt($walk, $containerPath)) {
				if ($verdict === ResolvedForm::WALK_OPEN) {
					return null;
				}

				$renderers[] = $form->getRendererClass();

				continue;
			}

			$judged = true;

			if ($verdict !== ResolvedForm::LOOKUP_ABSENT) {
				$class = $form->getShape()->getClassName();
				if ($containerPath !== [] || !$form->unresolvedOnlyOutside($name) || $class === null) {
					return null;
				}

				$questions[] = [$form->getRendererClass(), $form->getFormName() . '-' . $name, $class];
			}

			$renderers[] = $form->getRendererClass();
		}

		return $judged ? [$renderers, $questions] : null;
	}

}
