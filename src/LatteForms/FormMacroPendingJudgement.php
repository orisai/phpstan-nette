<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\PendingJudgement;
use function array_keys;
use function implode;
use function usort;

/**
 * @phpstan-import-type Pending from PendingFormMacroCollector
 */
// A form macro naming a control absent from every form of its renderers, some of them open only for outside adds: the
// control does not exist where nothing first-party code may do adds it to any of those forms, and may not exist where
// something may, the tip naming what.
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
		foreach ($pending as [$line, $formName, $path, $renderers, $questions]) {
			$key = $line . "\0" . $formName . "\0" . $path;
			if (isset($seen[$key])) {
				continue;
			}

			$seen[$key] = true;
			$reasons = [];
			foreach ($questions as [$renderer, $name, $class]) {
				foreach ($adds->reasons($renderer, $name, [$class]) as $reason) {
					$reasons[$reason] = true;
				}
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
