<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\ExistenceVerdict;
use OriPhpstan\Nette\Component\Tree\OffsetGetOverride;
use OriPhpstan\Nette\Component\Tree\PendingJudgement;
use OriPhpstan\Nette\Support\SentText;
use PHPStan\Node\CollectedDataNode;
use function array_keys;
use function implode;
use function usort;

/**
 * Judges a form macro naming a control absent from every form of its renderers, some open only for outside adds, by
 * what first-party code may add to those forms.
 *
 * @phpstan-import-type Pending from PendingFormMacroCollector
 */
final class FormMacroPendingJudgement implements PendingJudgement
{

	public function collectorType(): string
	{
		return PendingFormMacroCollector::class;
	}

	public function judge(string $file, array $entries, ChildAdds $adds, CollectedDataNode $collected): array
	{
		/** @var list<Pending> $pending */
		$pending = $entries;
		usort($pending, static fn (array $a, array $b): int => [$a[0], $a[2], $a[1]] <=> [$b[0], $b[2], $b[1]]);
		$passed = new PassedTags(SentText::decode($collected->get(FormTagCheckCollector::class)[$file] ?? []));
		$errors = [];
		$seen = [];
		foreach ($pending as $entry) {
			[$line, $formName, $path, $renderers, $questions] = $entry;
			$key = $line . "\0" . $formName . "\0" . $path;
			if (isset($seen[$key])) {
				continue;
			}

			$seen[$key] = true;
			$override = $entry[5];
			if ($override !== null && !$override[4]) {
				$errors[] = ExistenceVerdict::overridden(
					$override[0],
					$override[1],
					[$override[2], $override[3]],
					$file,
					$line,
				);

				continue;
			}

			$reasons = [];
			foreach ($questions as [$renderer, $name, $class]) {
				foreach ($adds->reasons($renderer, $name, [$class]) as $reason) {
					$reasons[$reason] = true;
				}
			}

			$why = $reasons === []
				? []
				: ['Code outside the method building the form may add it: ' . implode(
					'; ',
					array_keys($reasons),
				) . '.'];
			if ($override !== null) {
				$why = $why === [] ? [LatteFormsRule::missingTip($renderers)] : $why;
				$why[] = LatteFormsRule::subclassTip(OffsetGetOverride::subclassReason($override[2]));
			}

			// Only what may be missing is proven by the reads before the tag.
			if ($why !== [] && $entry[6] !== null && $passed->isPassed($entry[6])) {
				continue;
			}

			$errors[] = $why === []
				? LatteFormsRule::unknownControl($path, $formName, $renderers, $file, $line)
				: LatteFormsRule::possiblyUnknownControl(
					$path,
					$formName,
					$renderers,
					implode(' ', $why),
					$file,
					$line,
				);
		}

		return $errors;
	}

}
