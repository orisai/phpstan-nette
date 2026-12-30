<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\ExistenceProof;
use OriPhpstan\Nette\Support\SentText;
use PHPStan\Node\CollectedDataNode;
use function array_column;
use function array_intersect_key;
use function array_merge;
use function array_slice;
use function array_values;
use function count;
use function serialize;
use function sort;
use function usort;

/**
 * What FormTagCheckCollector collected of the tags of one template, by their references. A line with several tags of
 * one name has what is known of each of them.
 *
 * @phpstan-import-type FormTag from FormTagCheckCollector
 */
final class TagChecks
{

	/** @var array<int, array<string, list<FormTag>>> line => name pattern => tags */
	private array $tags = [];

	/** @var array<string, array<int, list<FormTag>>> name pattern => line of the reference => labels */
	private array $labels = [];

	/** @var list<list<ControlReference>> */
	private array $openings;

	private ?TagOrder $order = null;

	private ?PassedTags $passed = null;

	/**
	 * @param list<FormTag> $collected
	 * @param list<list<ControlReference>> $openings
	 */
	private function __construct(array $collected, array $openings)
	{
		$this->openings = $openings;
		$labels = [];
		foreach ($collected as $tag) {
			if ($tag[7] > 0) {
				$this->passed ??= new PassedTags($collected);
			}

			if ($tag[2]) {
				$labels[$tag[3]][] = $tag;
			} else {
				$this->tags[$tag[1]][$tag[3]][] = $tag;
			}
		}

		$lines = [];
		foreach ($labels === [] ? [] : array_merge(...$openings) as $reference) {
			if ($reference->getKind() === ControlReference::KIND_LABEL) {
				$lines[(string) $reference->getName()][] = $reference->getLine();
			}
		}

		// Latte 2 writes no line of a {label}, so its call has the line of the tag after it: the order tells them.
		foreach ($labels as $name => $tags) {
			$written = $lines[$name] ?? [];
			if (count($written) !== count($tags)) {
				continue;
			}

			sort($written);
			usort($tags, static fn (array $a, array $b): int => $a[1] <=> $b[1]);
			foreach ($written as $index => $line) {
				$this->labels[$name][$line][] = $tags[$index];
			}
		}
	}

	/**
	 * @param list<FormTag> $collected
	 * @param list<list<ControlReference>> $openings the references of each form and region of the template
	 */
	public static function of(array $collected, array $openings): self
	{
		return new self($collected, $openings);
	}

	/**
	 * @return array<string, list<FormTag>> by template
	 */
	public static function collected(CollectedDataNode $node): array
	{
		$collected = [];
		foreach (SentText::decode($node->get(FormTagCheckCollector::class)) as $perFile) {
			foreach ($perFile as $tag) {
				$collected[$tag[0]][] = $tag;
			}
		}

		return $collected;
	}

	/**
	 * @return list<ExistenceProof> what is proven at every tag the reference may be
	 */
	public function proofsOf(ControlReference $reference): array
	{
		$proofs = null;
		foreach ($this->tagsOf($reference) as $tag) {
			$ofTag = [];
			foreach ($tag[4] as [$receiver, $path]) {
				if ($receiver === FormTagCheckCollector::RENDERER) {
					$proof = new ExistenceProof(ExistenceProof::RENDERER, $path);
				} elseif ($receiver === FormTagCheckCollector::FORM && $reference->isOfFormVariable()) {
					$proof = new ExistenceProof(ExistenceProof::PLACE, $path);
				} elseif ($receiver === FormTagCheckCollector::CONTAINER && $reference->getContainerPath() !== []) {
					$proof = new ExistenceProof(ExistenceProof::PLACE, [...$reference->getContainerPath(), ...$path]);
				} else {
					continue;
				}

				$ofTag[serialize($proof->toArray())] = $proof;
			}

			$proofs = $proofs === null ? $ofTag : array_intersect_key($proofs, $ofTag);
		}

		return array_values($proofs ?? []);
	}

	/**
	 * @return list<ExistenceProof> what the reads every path to the reference passes prove
	 */
	public function passedOf(ControlReference $reference): array
	{
		if ($this->passed === null) {
			return [];
		}

		$this->order ??= new TagOrder($this->openings);
		$depth = $this->passed->depthOf($this->order->keyOf($reference));

		return $depth === 0 ? [] : [new ExistenceProof(ExistenceProof::PLACE, [
			...$reference->getContainerPath(),
			...array_slice(ComponentPath::split((string) $reference->getName()), 0, $depth),
		])];
	}

	/**
	 * @return array<string, string> normalised term => as written, of the conditions around every tag the reference may be
	 */
	public function conditionsOf(ControlReference $reference): array
	{
		$conditions = null;
		foreach ($this->tagsOf($reference) as $tag) {
			$ofTag = array_column($tag[5], 1, 0);
			$conditions = $conditions === null ? $ofTag : array_intersect_key($conditions, $ofTag);
		}

		return $conditions ?? [];
	}

	/**
	 * @return list<FormTag>
	 */
	private function tagsOf(ControlReference $reference): array
	{
		$name = (string) $reference->getName();

		return $reference->getKind() === ControlReference::KIND_LABEL
			? $this->labels[$name][$reference->getLine()] ?? []
			: $this->tags[$reference->getLine()][$name] ?? [];
	}

}
