<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteComponent;

use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\PendingJudgement;
use PHPStan\Node\CollectedDataNode;
use function array_values;
use function usort;

/**
 * @phpstan-import-type Pending from PendingTemplateExistenceCollector
 */
final class TemplatePendingJudgement implements PendingJudgement
{

	private ChildExistence $existence;

	public function __construct(ChildExistence $existence)
	{
		$this->existence = $existence;
	}

	public function collectorType(): string
	{
		return PendingTemplateExistenceCollector::class;
	}

	public function judge(string $file, array $entries, ChildAdds $adds, CollectedDataNode $collected): array
	{
		/** @var list<Pending> $pending */
		$pending = $entries;
		usort($pending, static fn (array $a, array $b): int => [$a[3], $a[2], $a[0]] <=> [$b[3], $b[2], $b[0]]);
		$errors = [];
		$seen = [];
		foreach ($pending as $entry) {
			[$name, $owner, $variable, $line, $partials, $tip, $caught, $override, $possible, $isForm] = $entry;
			$key = $line . "\0" . $variable . "\0" . $name;
			if (isset($seen[$key]) || $partials === []) {
				continue;
			}

			$seen[$key] = true;
			$answers = [];
			foreach ($partials as $class => $partial) {
				$answers[$class] = ChildExistence::ofRead($this->existence->resolved($partial, $adds));
			}

			[$presence, $reasons] = ChildExistence::joined(array_values($answers));
			$error = TemplateExistenceVerdict::error(
				$name,
				$owner,
				$presence,
				$reasons,
				$answers,
				$variable,
				$line,
				$caught,
				$tip,
				$file,
				ChildExistence::closedTips(array_values($partials)),
				$override,
				$possible,
				$isForm,
			);
			if ($error !== null) {
				$errors[] = $error;
			}
		}

		return $errors;
	}

}
