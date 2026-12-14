<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use function array_map;
use function array_merge;
use function array_values;
use function ksort;
use function usort;
use const SORT_STRING;

/**
 * @phpstan-type ProbeShape array{path: string, kind: self::PROBE_*, result: bool|string}
 * @phpstan-type DiscoveryShape array{viewCandidates: array<array-key, list<CandidateShape>>, layoutCandidates: list<CandidateShape>, opaques: list<array{reason: string, line: int|null}>, existenceSet: list<ProbeShape>, missing: list<array{path: string, file: string, line: int, reason: string}>, uncalledRenders: array<string, list<string>>}
 * @phpstan-import-type CandidateShape from CandidatePath
 */
final class DiscoveryFact
{

	public const PROBE_DIR = 'dir';

	public const PROBE_FILE = 'file';

	// The formulas' reverse operation reads a directory LISTING, which no stat re-probe can
	// re-validate: its recorded result is TemplateDirectoryListing's digest, not a boolean.
	public const PROBE_LISTING = 'listing';

	public const PROBE_CONTENT = 'content';

	// array-key, not string: PHP coerces a numeric view name (the 404/405 error views) to an int
	// key on the way in, so every consumer casts it back.
	/** @var array<array-key, list<CandidatePath>> */
	private array $viewCandidates;

	/** @var list<CandidatePath> */
	private array $layoutCandidates;

	/** @var list<array{reason: string, line: int|null}> */
	private array $opaques;

	// Absolute probed paths, each tagged with the probe kind that produced its result - the same
	// entries the PhpFactsCache envelope re-probes (by kind) at load time.
	/** @var list<ProbeShape> */
	private array $existenceSet;

	/** @var list<array{path: string, file: string, line: int, reason: string}> */
	private array $missing;

	/** @var array<string, list<string>> */
	private array $uncalledRenders;

	/**
	 * @param array<array-key, list<CandidatePath>> $viewCandidates
	 * @param list<CandidatePath> $layoutCandidates
	 * @param list<array{reason: string, line: int|null}> $opaques
	 * @param list<ProbeShape> $existenceSet
	 * @param list<array{path: string, file: string, line: int, reason: string}> $missing
	 * @param array<string, list<string>> $uncalledRenders the templates the methods no call that may run enters render,
	 *                                                     project-relative, with those methods
	 */
	public function __construct(
		array $viewCandidates,
		array $layoutCandidates,
		array $opaques,
		array $existenceSet,
		array $missing = [],
		array $uncalledRenders = []
	)
	{
		$this->missing = $missing;
		ksort($uncalledRenders, SORT_STRING);
		$this->uncalledRenders = $uncalledRenders;
		ksort($viewCandidates, SORT_STRING);
		$this->viewCandidates = $viewCandidates;
		$this->layoutCandidates = $layoutCandidates;
		$this->opaques = $opaques;
		usort(
			$existenceSet,
			static fn (array $a, array $b): int => [$a['path'], $a['kind']] <=> [$b['path'], $b['kind']],
		);
		$this->existenceSet = $existenceSet;
	}

	// A setFile() or render() file some traced path renders is chosen for the view it is rendered with, however
	// conditional its write.

	// Templates a traced render names that no candidate holds yet - a literal file, a file a pattern matches -
	// chosen for the view they are rendered with, with the probes that read them.

	/**
	 * @param DiscoveryShape $data
	 */
	public static function fromArray(array $data): self
	{
		$viewCandidates = [];
		foreach ($data['viewCandidates'] as $view => $candidates) {
			$viewCandidates[$view] = array_map(
				static fn (array $candidate): CandidatePath => CandidatePath::fromArray($candidate),
				$candidates,
			);
		}

		return new self(
			$viewCandidates,
			array_map(
				static fn (array $candidate): CandidatePath => CandidatePath::fromArray($candidate),
				$data['layoutCandidates'],
			),
			$data['opaques'],
			$data['existenceSet'],
			$data['missing'],
			$data['uncalledRenders'],
		);
	}

	/**
	 * @param array<array-key, list<CandidatePath>> $added view bucket => candidates
	 * @param list<ProbeShape> $probes
	 */
	public function withAddedCandidates(array $added, array $probes): self
	{
		$viewCandidates = $this->viewCandidates;
		foreach ($added as $view => $candidates) {
			$present = [];
			foreach ($viewCandidates[$view] ?? [] as $candidate) {
				$present[$candidate->getPath()] = true;
			}

			foreach ($candidates as $candidate) {
				if (!isset($present[$candidate->getPath()])) {
					$viewCandidates[$view][] = $candidate;
					$present[$candidate->getPath()] = true;
				}
			}
		}

		$existence = [];
		foreach (array_merge($this->existenceSet, $probes) as $probe) {
			$existence[$probe['path'] . "\0" . $probe['kind']] = $probe;
		}

		return new self(
			$viewCandidates,
			$this->layoutCandidates,
			$this->opaques,
			array_values($existence),
			$this->missing,
			$this->uncalledRenders,
		);
	}

	/**
	 * @param array<string, list<string>> $uncalledRenders
	 */
	public function withUncalledRenders(array $uncalledRenders): self
	{
		return new self(
			$this->viewCandidates,
			$this->layoutCandidates,
			$this->opaques,
			$this->existenceSet,
			$this->missing,
			$uncalledRenders,
		);
	}

	/**
	 * @param callable(string, string): bool $rendered view bucket, candidate path
	 */
	public function withRenderedCandidates(callable $rendered): self
	{
		$viewCandidates = [];
		foreach ($this->viewCandidates as $view => $candidates) {
			$list = [];
			foreach ($candidates as $candidate) {
				if (
					!$candidate->isChosen()
					&& $candidate->exists()
					&& $candidate->getKind() !== CandidatePath::KIND_FORMULA
					&& $rendered((string) $view, $candidate->getPath())
				) {
					$candidate = new CandidatePath($candidate->getPath(), true, true, $candidate->getKind());
				}

				$list[] = $candidate;
			}

			$viewCandidates[$view] = $list;
		}

		return new self(
			$viewCandidates,
			$this->layoutCandidates,
			$this->opaques,
			$this->existenceSet,
			$this->missing,
			$this->uncalledRenders,
		);
	}

	/**
	 * @return array<array-key, list<CandidatePath>>
	 */
	public function getViewCandidates(): array
	{
		return $this->viewCandidates;
	}

	/**
	 * @return list<CandidatePath>
	 */
	public function getLayoutCandidates(): array
	{
		return $this->layoutCandidates;
	}

	/**
	 * @return list<array{reason: string, line: int|null}>
	 */
	public function getOpaques(): array
	{
		return $this->opaques;
	}

	/**
	 * @return list<array{path: string, file: string, line: int, reason: string}>
	 */
	public function getMissing(): array
	{
		return $this->missing;
	}

	/**
	 * @param list<array{reason: string, line: int|null}> $opaques
	 * @param list<array{path: string, file: string, line: int, reason: string}> $missing
	 * @param list<ProbeShape> $probes
	 */
	public function withLocated(array $opaques, array $missing, array $probes): self
	{
		$existence = [];
		foreach (array_merge($this->existenceSet, $probes) as $probe) {
			$existence[$probe['path'] . "\0" . $probe['kind']] = $probe;
		}

		return new self(
			$this->viewCandidates,
			$this->layoutCandidates,
			array_merge($this->opaques, $opaques),
			array_values($existence),
			array_merge($this->missing, $missing),
			$this->uncalledRenders,
		);
	}

	/**
	 * @return array<string, list<string>> the templates the methods no call that may run enters render, project-relative,
	 *                                     with those methods
	 */
	public function getUncalledRenders(): array
	{
		return $this->uncalledRenders;
	}

	/**
	 * @return list<ProbeShape>
	 */
	public function getExistenceSet(): array
	{
		return $this->existenceSet;
	}

	/**
	 * @return DiscoveryShape
	 */
	public function toArray(): array
	{
		$viewCandidates = [];
		foreach ($this->viewCandidates as $view => $candidates) {
			$viewCandidates[$view] = array_map(
				static fn (CandidatePath $candidate): array => $candidate->toArray(),
				$candidates,
			);
		}

		return [
			'viewCandidates' => $viewCandidates,
			'layoutCandidates' => array_map(
				static fn (CandidatePath $candidate): array => $candidate->toArray(),
				$this->layoutCandidates,
			),
			'opaques' => $this->opaques,
			'missing' => $this->missing,
			'existenceSet' => $this->existenceSet,
			'uncalledRenders' => $this->uncalledRenders,
		];
	}

}
