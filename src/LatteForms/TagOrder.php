<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Latte\Forms\ControlReference;
use SplObjectStorage;
use function count;
use function usort;

/**
 * Which of the tags of one kind and name on a line, or of the labels of one name in the template, a reference is.
 *
 * @phpstan-type TagKey array{kind: string, name: string, line: int, nth: int, of: positive-int}
 */
final class TagOrder
{

	/** @var SplObjectStorage<ControlReference, TagKey> */
	private SplObjectStorage $keys;

	/**
	 * @param list<list<ControlReference>> $openings the references of each form and region of the template, in its order
	 */
	public function __construct(array $openings)
	{
		$this->keys = new SplObjectStorage();
		$groups = [];
		foreach ($openings as $opening => $references) {
			foreach ($references as $position => $reference) {
				$kind = $reference->getKind();
				$line = $kind === ControlReference::KIND_LABEL ? 0 : $reference->getLine();
				$groups[$kind . "\0" . $line . "\0" . $reference->getName()][] = [
					$reference->getLine(),
					$opening,
					$position,
					$reference,
				];
			}
		}

		foreach ($groups as $group) {
			usort(
				$group,
				static fn (array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]],
			);
			$openingOn = [];
			foreach ($group as [$line, $opening]) {
				// The tags of two forms on one line have no order between them.
				if (($openingOn[$line] ??= $opening) !== $opening) {
					continue 2;
				}
			}

			foreach ($group as $nth => [$line, , , $reference]) {
				$this->keys[$reference] = [
					'kind' => $reference->getKind(),
					'name' => (string) $reference->getName(),
					'line' => $line,
					'nth' => $nth,
					'of' => count($group),
				];
			}
		}
	}

	/**
	 * @return TagKey|null null where the tags of the line do not tell the reference
	 */
	public function keyOf(ControlReference $reference): ?array
	{
		return $this->keys[$reference] ?? null;
	}

}
