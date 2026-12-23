<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\ExistenceVerdict;
use OriPhpstan\Nette\Component\Tree\OffsetGetOverride;
use OriPhpstan\Nette\Component\Tree\PendingJudgement;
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

	public function judge(string $file, array $entries, ChildAdds $adds): array
	{
		/** @var list<Pending> $pending */
		$pending = $entries;
		usort($pending, static fn (array $a, array $b): int => [$a[0], $a[2], $a[1]] <=> [$b[0], $b[2], $b[1]]);
		$errors = [];
		$seen = [];
		foreach ($pending as $entry) {
			[$line, $formName, $path, $renderers, $questions] = $entry;
			$key = $line . "\0" . $formName . "\0" . $path;
			if (isset($seen[$key])) {
				continue;
			}

			$seen[$key] = true;
			$override = $entry[5] ?? null;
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

			if ($override !== null) {
				$errors[] = LatteFormsRule::missingUnlessOfSubclass(
					$override[0],
					$override[1],
					[OffsetGetOverride::subclassReason($override[2]), ...array_keys($reasons)],
					$file,
					$line,
				);

				continue;
			}

			$errors[] = $reasons === []
				? LatteFormsRule::unknownControl($path, $formName, $renderers, $file, $line)
				: LatteFormsRule::possiblyUnknownControl(
					$path,
					$formName,
					$renderers,
					'Code outside the method building the form may add it: ' . implode(
						'; ',
						array_keys($reasons),
					) . '.',
					$file,
					$line,
				);
		}

		return $errors;
	}

}
