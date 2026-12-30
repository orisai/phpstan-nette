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
 * @phpstan-type OpenRender array{by: string, variables: list<string>, reason: string|null, file: string|null, line: int|null, customs?: array<'filter'|'function'|'tag', non-empty-list<string>>}
 * @phpstan-type DiscoveryShape array{viewCandidates: array<array-key, list<CandidateShape>>, layoutCandidates: list<CandidateShape>, opaques: list<array{reason: string, line: int|null}>, existenceSet: list<ProbeShape>, missing: list<array{path: string, file: string, line: int, reason: string}>, uncalledRenders: array<string, list<string>>, bindings?: list<array{path: string, binding: string}>, openRenders?: list<OpenRender>}
 * @phpstan-import-type CandidateShape from CandidatePath
 */
final class DiscoveryFact
{

	public const PROBE_DIR = 'dir';

	public const PROBE_FILE = 'file';

	/** A directory listing, recorded as TemplateDirectoryListing's digest rather than a boolean. */
	public const PROBE_LISTING = 'listing';

	public const PROBE_CONTENT = 'content';

	/**
	 * The candidates by view; PHP turns a numeric view name (an error view) into an int key, so consumers cast it back.
	 *
	 * @var array<array-key, list<CandidatePath>>
	 */
	private array $viewCandidates;

	/** @var list<CandidatePath> */
	private array $layoutCandidates;

	/** @var list<array{reason: string, line: int|null}> */
	private array $opaques;

	/**
	 * Absolute probed paths, each with the kind of its probe, as the PhpFactsCache envelope re-probes them.
	 *
	 * @var list<ProbeShape>
	 */
	private array $existenceSet;

	/** @var list<array{path: string, file: string, line: int, reason: string}> */
	private array $missing;

	/** @var array<string, list<string>> */
	private array $uncalledRenders;

	/** @var list<array{path: string, binding: string}> */
	private array $bindings;

	/** @var list<OpenRender> */
	private array $openRenders;

	/**
	 * @param array<array-key, list<CandidatePath>> $viewCandidates
	 * @param list<CandidatePath> $layoutCandidates
	 * @param list<array{reason: string, line: int|null}> $opaques
	 * @param list<ProbeShape> $existenceSet
	 * @param list<array{path: string, file: string, line: int, reason: string}> $missing
	 * @param array<string, list<string>> $uncalledRenders the templates the methods no call that may run enters render,
	 *                                                     project-relative, with those methods
	 * @param list<array{path: string, binding: string}> $bindings the templates a component library's own templates
	 *        include by a path handed to it, project-relative, each with the edges the include gives encoded
	 * @param list<OpenRender> $openRenders the renders of a file the analysis does not know, each in words with the
	 *        variables it may pass; `reason` for one no opaque states, with its site
	 */
	public function __construct(
		array $viewCandidates,
		array $layoutCandidates,
		array $opaques,
		array $existenceSet,
		array $missing = [],
		array $uncalledRenders = [],
		array $bindings = [],
		array $openRenders = []
	)
	{
		usort(
			$openRenders,
			static fn (array $a, array $b): int => [$a['by'], $a['file'] ?? '', $a['line'] ?? 0, $a['variables']]
				<=> [$b['by'], $b['file'] ?? '', $b['line'] ?? 0, $b['variables']],
		);
		$this->openRenders = $openRenders;
		usort(
			$bindings,
			static fn (array $a, array $b): int => [$a['path'], $a['binding']] <=> [$b['path'], $b['binding']],
		);
		$this->bindings = $bindings;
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
			$data['bindings'] ?? [],
			$data['openRenders'] ?? [],
		);
	}

	/**
	 * Templates a traced render names that no candidate holds yet, chosen for the view they are rendered with, with the
	 * probes that read them.
	 *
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
			$this->bindings,
			$this->openRenders,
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
			$this->bindings,
			$this->openRenders,
		);
	}

	/**
	 * A setFile() or render() file some traced path renders chosen for the view it is rendered with, however
	 * conditional its write.
	 *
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
			$this->bindings,
			$this->openRenders,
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
			$this->bindings,
			$this->openRenders,
		);
	}

	/**
	 * @param list<array{reason: string, line: int|null}> $opaques
	 * @param list<array{path: string, file: string, line: int, reason: string}> $missing
	 * @param list<ProbeShape> $probes
	 * @param list<array{path: string, binding: string}> $bindings
	 */
	public function withBindings(array $opaques, array $missing, array $probes, array $bindings): self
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
			array_merge($this->bindings, $bindings),
			$this->openRenders,
		);
	}

	/**
	 * @param list<OpenRender> $openRenders
	 */
	public function withOpenRenders(array $openRenders): self
	{
		return new self(
			$this->viewCandidates,
			$this->layoutCandidates,
			$this->opaques,
			$this->existenceSet,
			$this->missing,
			$this->uncalledRenders,
			$this->bindings,
			array_merge($this->openRenders, $openRenders),
		);
	}

	/**
	 * @return list<OpenRender> the renders of a file the analysis does not know
	 */
	public function getOpenRenders(): array
	{
		return $this->openRenders;
	}

	/**
	 * @return list<array{path: string, binding: string}>
	 */
	public function getBindings(): array
	{
		return $this->bindings;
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

		$array = [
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
		if ($this->bindings !== []) {
			$array['bindings'] = $this->bindings;
		}

		if ($this->openRenders !== []) {
			$array['openRenders'] = $this->openRenders;
		}

		return $array;
	}

}
