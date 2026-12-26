<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use function array_chunk;
use function array_column;
use function array_filter;
use function array_values;
use function count;
use function min;
use function usort;

/**
 * How much of its name each tag of one template finds read before it. A template compiled for several contexts has
 * each tag once per context.
 *
 * @phpstan-import-type FormTag from FormTagCheckCollector
 * @phpstan-import-type TagKey from TagOrder
 */
final class PassedTags
{

	/** @var list<FormTag> */
	private array $tags;

	/**
	 * @param list<FormTag> $tags the tags of the template in the order of its compiled code
	 */
	public function __construct(array $tags)
	{
		$this->tags = $tags;
	}

	/**
	 * @param TagKey $key
	 */
	public function isPassed(array $key): bool
	{
		return $this->depthOf($key) === count(ComponentPath::split($key['name']));
	}

	/**
	 * @param TagKey|null $key
	 * @return int how many components of the name are read before the tag, on every path and in every context
	 */
	public function depthOf(?array $key): int
	{
		if ($key === null) {
			return 0;
		}

		$ofName = array_values(array_filter(
			$this->tags,
			static fn (array $tag): bool => $tag[3] === $key['name'] && $tag[2] === self::isLabel($key),
		));
		$tags = self::isLabel($key) ? self::labels($ofName, $key) : self::onLine($ofName, $key);
		$depths = [];
		foreach ($tags as $index => $tag) {
			if ($index % $key['of'] === $key['nth']) {
				$depths[] = $tag[7];
			}
		}

		return $depths === [] || count($tags) % $key['of'] !== 0 ? 0 : min($depths);
	}

	/**
	 * @param list<FormTag> $tags
	 * @param TagKey $key
	 * @return list<FormTag>
	 */
	private static function onLine(array $tags, array $key): array
	{
		$found = [];
		foreach ($tags as $tag) {
			if ($tag[1] !== $key['line']) {
				continue;
			}

			if ($tag[6] === null) {
				return [];
			}

			if ($tag[6] === $key['kind']) {
				$found[] = $tag;
			}
		}

		return $found;
	}

	/**
	 * Latte 2 writes no line of a {label}, so its call has the line of the tag after it: the order tells them.
	 *
	 * @param list<FormTag> $tags
	 * @param TagKey $key
	 * @return list<FormTag>
	 */
	private static function labels(array $tags, array $key): array
	{
		if (count($tags) % $key['of'] !== 0) {
			return [];
		}

		$labels = [];
		$lines = null;
		foreach (array_chunk($tags, $key['of']) as $context) {
			$ordered = [];
			foreach ($context as $index => $tag) {
				$ordered[] = [$tag[1], $index, $tag];
			}

			usort($ordered, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
			$lines ??= array_column($ordered, 0);
			if ($lines !== array_column($ordered, 0)) {
				return []; // @codeCoverageIgnore each context compiles the whole template
			}

			$labels = [...$labels, ...array_column($ordered, 2)];
		}

		return $labels;
	}

	/**
	 * @param TagKey $key
	 */
	private static function isLabel(array $key): bool
	{
		return $key['kind'] === ControlReference::KIND_LABEL;
	}

}
