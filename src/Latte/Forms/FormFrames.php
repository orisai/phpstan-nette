<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Forms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use function array_values;
use function count;
use function is_int;

/**
 * Collects the form scopes and regions of one template from the scopes open around each tag: a tag belongs to the
 * innermost form open around it, to the innermost define, or to the region outside both.
 *
 * @phpstan-type Frame array{kind: self::FRAME_*, siteIndex: int, container: string|null, line: int, guard: list<string>|null, ...}
 * @phpstan-type Location array{site: int|null, block: string|null, containerPath: list<string>, dynamicNames: list<array{int, string}>, guards: list<list<string>|null>}
 */
final class FormFrames
{

	public const FRAME_FORM = 'form';

	/** Its `container` is the name pattern of the container, null for an argument that is none. */
	public const FRAME_CONTAINER = 'container';

	/** An existence check of a component; its `guard` is the checked path. */
	public const FRAME_GUARD = 'guard';

	/** A named block rendered in place; its `container` is the name. */
	public const FRAME_BLOCK = 'block';

	/** A define, rendered only where it is called; its `container` is the name, '' for one that is no literal. */
	public const FRAME_DEFINE = 'define';

	/** @var list<array{name: string|null, line: int, scope: bool, block: string|null}> */
	private array $sites = [];

	/** @var array<int, list<ControlReference>> */
	private array $references = [];

	/** @var array<int, list<FormOutlet>> */
	private array $outlets = [];

	/** @var array<string, array{string|null, list<ControlReference>, list<FormOutlet>}> */
	private array $regions = [];

	/** @var array<int, int> line => includes read on it */
	private array $includes = [];

	/**
	 * @param list<Frame> $frames
	 * @return int the index of the site
	 */
	public function openForm(?string $name, int $line, array $frames = [], bool $scope = false): int
	{
		$location = $scope ? self::locate($frames) : null;
		$this->sites[] = [
			'name' => $name,
			'line' => $line,
			'scope' => $scope,
			'block' => $location === null ? null : $location['block'],
		];

		return count($this->sites) - 1;
	}

	/**
	 * @param ControlReference::KIND_* $kind
	 * @param list<Frame> $frames
	 * @return array{int|string, int}|null where the reference is kept, for guard(); null below a container that is no name pattern
	 */
	public function addReference(string $kind, ?string $name, int $line, array $frames): ?array
	{
		$location = self::locate($frames);
		if ($location === null) {
			return null;
		}

		$dynamicNames = $location['dynamicNames'];
		if ($name !== null && ComponentNameSyntax::hasDynamicSegment($name)) {
			$dynamicNames[] = [$line, $name];
		}

		$reference = new ControlReference(
			$kind,
			$name,
			$location['containerPath'],
			$line,
			$location['site'] !== null
				? ExistenceGuard::covers($location['guards'], $location['containerPath'], $name)
				: ExistenceGuard::mayCover($location['guards'], $location['containerPath'], $name),
			ComponentNameSyntax::sortedNames($dynamicNames),
		);

		if ($location['site'] !== null) {
			$this->references[$location['site']][] = $reference;

			return [$location['site'], count($this->references[$location['site']]) - 1];
		}

		$key = $this->region($location['block']);
		$this->regions[$key][1][] = $reference;

		return [$key, count($this->regions[$key][1]) - 1];
	}

	/**
	 * Marks a kept reference as guarded where the check names it: an element's n:ifset covers its n:name on either side.
	 *
	 * @param array{int|string, int} $kept
	 * @param list<string>|null $guard
	 */
	public function guard(array $kept, ?array $guard): void
	{
		[$owner, $index] = $kept;
		$references = is_int($owner) ? $this->references[$owner] : $this->regions[$owner][1];
		$reference = $references[$index];
		$covers = is_int($owner)
			? ExistenceGuard::covers([$guard], $reference->getContainerPath(), $reference->getName())
			: ExistenceGuard::mayCover([$guard], $reference->getContainerPath(), $reference->getName());
		if (!$covers) {
			return;
		}

		$references[$index] = $reference->asGuarded();
		if (is_int($owner)) {
			$this->references[$owner] = array_values($references);
		} else {
			$this->regions[$owner][1] = array_values($references);
		}
	}

	/**
	 * @param list<Frame> $frames
	 */
	public function addInclude(int $line, array $frames): void
	{
		$order = $this->includes[$line] ?? 0;
		$this->includes[$line] = $order + 1;
		$this->addOutlet(FormOutlet::KIND_INCLUDE, null, $line, $order, $frames);
	}

	/**
	 * @param FormOutlet::KIND_* $kind
	 * @param list<Frame> $frames
	 */
	public function addBlock(string $kind, string $name, int $line, array $frames): void
	{
		$this->addOutlet($kind, $name, $line, 0, $frames);
	}

	/**
	 * @return list<FormSite>
	 */
	public function sites(): array
	{
		$sites = [];
		foreach ($this->sites as $index => $site) {
			$sites[] = new FormSite(
				$site['name'],
				$site['line'],
				$this->references[$index] ?? [],
				$this->outlets[$index] ?? [],
				$site['scope'],
				$site['block'],
			);
		}

		return $sites;
	}

	/**
	 * @return list<FormRegion>
	 */
	public function regions(): array
	{
		$regions = [];
		foreach ($this->regions as [$block, $references, $outlets]) {
			$regions[] = new FormRegion($block, $references, $outlets);
		}

		return $regions;
	}

	/**
	 * @param FormOutlet::KIND_* $kind
	 * @param list<Frame> $frames
	 */
	private function addOutlet(string $kind, ?string $block, int $line, int $order, array $frames): void
	{
		$location = self::locate($frames);
		if ($location === null) {
			return;
		}

		$outlet = new FormOutlet(
			$kind,
			$block,
			$line,
			$order,
			$location['containerPath'],
			ComponentNameSyntax::sortedNames($location['dynamicNames']),
			$location['guards'],
		);
		if ($location['site'] !== null) {
			$this->outlets[$location['site']][] = $outlet;

			return;
		}

		$this->regions[$this->region($location['block'])][2][] = $outlet;
	}

	private function region(?string $block): string
	{
		$key = $block === null ? "\0main" : 'block ' . $block;
		$this->regions[$key] ??= [$block, [], []];

		return $key;
	}

	/**
	 * @param list<Frame> $frames
	 * @return Location|null null below a container that is no name pattern, whose names cannot be resolved
	 */
	private static function locate(array $frames): ?array
	{
		$path = [];
		$dynamicNames = [];
		$guards = [];
		$inBlock = null;
		$outside = false;
		for ($i = count($frames) - 1; $i >= 0; $i--) {
			$frame = $frames[$i];
			$here = [
				'site' => null,
				'block' => $frame['container'],
				'containerPath' => $path,
				'dynamicNames' => $dynamicNames,
				'guards' => $guards,
			];

			if ($frame['kind'] === self::FRAME_GUARD) {
				$guards[] = $frame['guard'];
			} elseif ($frame['kind'] === self::FRAME_FORM) {
				return $outside ? null : ['site' => $frame['siteIndex'], 'block' => null] + $here;
			} elseif ($frame['kind'] === self::FRAME_DEFINE) {
				return $inBlock ?? ($outside ? null : $here);
			} elseif ($frame['kind'] === self::FRAME_BLOCK) {
				$inBlock ??= $outside ? null : $here;
			} elseif ($frame['container'] === null) {
				$outside = true;
			} else {
				$path = [...ComponentPath::split($frame['container']), ...$path];
				if (ComponentNameSyntax::hasDynamicSegment($frame['container'])) {
					$dynamicNames[] = [$frame['line'], $frame['container']];
				}
			}
		}

		if ($inBlock !== null) {
			return $inBlock;
		}

		return $outside
			? null
			: [
				'site' => null,
				'block' => null,
				'containerPath' => $path,
				'dynamicNames' => $dynamicNames,
				'guards' => $guards,
			];
	}

}
