<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Shape\ReadFollowUpNodeVisitor;
use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\ExistenceVerdict;
use OriPhpstan\Nette\Component\Tree\PendingJudgement;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Node\CollectedDataNode;
use function implode;
use function serialize;
use function usort;

/**
 * @phpstan-import-type FormPending from FormPendingExistenceCollector
 */
final class FormExistencePendingJudgement implements PendingJudgement
{

	public const READ = 'read';

	public const CAUGHT_READ = 'caught read';

	private ChildExistence $existence;

	public function __construct(ChildExistence $existence)
	{
		$this->existence = $existence;
	}

	public function collectorType(): string
	{
		return FormPendingExistenceCollector::class;
	}

	public function judge(string $file, array $entries, ChildAdds $adds, CollectedDataNode $collected): array
	{
		/** @var list<FormPending> $pending */
		$pending = $entries;
		usort($pending, static fn (array $a, array $b): int => [$a[2], $a[1], $a[0]] <=> [$b[2], $b[1], $b[0]]);
		$errors = [];
		$seen = [];
		foreach ($pending as $entry) {
			$key = serialize($entry);
			if (isset($seen[$key])) {
				continue;
			}

			$seen[$key] = true;
			[$kind, $name, $line, $partials, $followUp] = $entry;
			$answers = [];
			foreach ($partials as $partial) {
				$answers[] = $this->existence->resolved($partial, $adds);
			}

			[$presence, $reasons] = ChildExistence::joined($answers);
			$override = $entry[5] ?? null;
			if ($override !== null) {
				$never = $presence === Certainty::NEVER && $reasons === [];
				if ($presence !== Certainty::HAPPENS && ($never || $kind !== self::CAUGHT_READ)) {
					$errors[] = ExistenceVerdict::overridden(
						$name,
						$override[0],
						[$override[1], $override[2]],
						$file,
						$line,
					);
				}

				continue;
			}

			if ($presence === Certainty::NEVER && $reasons === []) {
				$error = RuleErrorBuilder::message("Form component '" . $name . "' does not exist.")
					->identifier('orisai.nette.component.noSuchComponent')
					->file($file)
					->line($line);
				if ($followUp !== null) {
					$error->tip(ReadFollowUpNodeVisitor::tip($followUp));
				}

				$errors[] = $error->build();

				continue;
			}

			if ($kind === self::CAUGHT_READ || $presence === Certainty::HAPPENS) {
				continue;
			}

			$errors[] = RuleErrorBuilder::message("Form component '" . $name . "' may not exist.")
				->identifier('orisai.nette.component.possiblyNoSuchComponent')
				->tip(
					($reasons === []
						? 'The form holds it on some paths only'
						: 'Code outside the method building the form may add it: ' . implode('; ', $reasons))
					. '. Check it with isset() or getComponent($name, false) first.',
				)
				->file($file)
				->line($line)
				->build();
		}

		return $errors;
	}

}
