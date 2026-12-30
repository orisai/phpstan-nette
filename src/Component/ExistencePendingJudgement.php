<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Component;

use OriPhpstan\Nette\Component\Access\ScopeTagPathRule;
use OriPhpstan\Nette\Component\Adds\ComponentAdds;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Component\Tree\ChildAdds;
use OriPhpstan\Nette\Component\Tree\ChildExistence;
use OriPhpstan\Nette\Component\Tree\ExistenceVerdict;
use OriPhpstan\Nette\Component\Tree\PendingJudgement;
use PHPStan\Node\CollectedDataNode;
use function assert;
use function serialize;
use function usort;

/**
 * @phpstan-import-type Pending from PendingExistenceCollector
 * @phpstan-import-type Partial from ChildExistence
 */
final class ExistencePendingJudgement implements PendingJudgement
{

	public const READ = 'read';

	public const CAUGHT_READ = 'caught read';

	public const DUMP = 'dump';

	public const TAG = 'tag';

	private ChildExistence $existence;

	public function __construct(ChildExistence $existence)
	{
		$this->existence = $existence;
	}

	public function collectorType(): string
	{
		return PendingExistenceCollector::class;
	}

	public function judge(string $file, array $entries, ChildAdds $adds, CollectedDataNode $collected): array
	{
		/** @var list<Pending> $pending */
		$pending = $entries;
		usort($pending, static fn (array $a, array $b): int => [$a[3], $a[0], $a[1]] <=> [$b[3], $b[0], $b[1]]);
		$errors = [];
		$seen = [];
		foreach ($pending as $entry) {
			$key = serialize($entry);
			if (isset($seen[$key])) {
				continue;
			}

			$seen[$key] = true;
			[$kind, $name, $owner, $line, $partials, $followUp] = $entry;
			if ($kind === self::DUMP) {
				assert($adds instanceof ComponentAdds);
				$errors[] = ComponentAddsDumpRule::dump($owner, $name, $adds)->file($file)->line($line)->build();

				continue;
			}

			if ($kind === self::TAG) {
				if ($this->isUnknownPath($partials, $adds)) {
					$errors[] = ScopeTagPathRule::error($name, $owner, (string) $followUp)->file($file)->line(
						$line,
					)->build();
				}

				continue;
			}

			$answers = $this->answers($partials, $adds);
			if ($answers === []) {
				continue;
			}

			[$presence, $reasons] = ChildExistence::joined($answers);
			$error = $kind === self::READ || $kind === self::CAUGHT_READ
				? ExistenceVerdict::read(
					$name,
					$owner,
					$presence,
					$reasons,
					$kind === self::CAUGHT_READ,
					$file,
					$line,
					$followUp,
					ChildExistence::closedTips($partials),
					$entry[6] ?? null,
				)
				: ExistenceVerdict::check($name, $owner, $kind, $presence, $reasons, $file, $line);
			if ($error !== null) {
				$errors[] = $error;
			}
		}

		return $errors;
	}

	/**
	 * Whether the class of a tag holds no component at the path it names.
	 *
	 * @param list<Partial> $partials the answers of the pending entry of the tag
	 */
	public function isUnknownPath(array $partials, ChildAdds $adds): bool
	{
		$answers = $this->answers($partials, $adds);
		if ($answers === []) {
			return false;
		}

		[$presence, $reasons] = ChildExistence::joined($answers);

		return $presence === Certainty::NEVER && $reasons === [];
	}

	/**
	 * @param list<Partial> $partials
	 * @return list<array{Certainty::*, list<string>}>
	 */
	private function answers(array $partials, ChildAdds $adds): array
	{
		$answers = [];
		foreach ($partials as $partial) {
			$answers[] = $this->existence->resolved($partial, $adds);
		}

		return $answers;
	}

}
