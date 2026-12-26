<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use function array_unique;
use function array_values;
use function in_array;

/** The join of a name's absence over the forms of every linked renderer. */
final class AbsenceJoin
{

	/**
	 * @param list<ResolvedForm> $forms
	 * @param list<string> $containerPath
	 * @return array{list<string>, list<array{string, string, string}>}|null the renderers of every form, and per form open only for outside adds its renderer, the path of the name and the form's class; null for no certain verdict
	 */
	public static function of(array $forms, array $containerPath, string $name, bool $rowsProven): ?array
	{
		$renderers = [];
		$questions = [];
		$judged = false;
		foreach ($forms as $form) {
			$walk = $form->walk($containerPath, $name, $rowsProven);
			$verdict = $walk[0];

			if (in_array($verdict, [ResolvedForm::LOOKUP_PRESENT, ResolvedForm::WALK_PARTLY], true)) {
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

		return $judged ? [array_values(array_unique($renderers)), $questions] : null;
	}

}
