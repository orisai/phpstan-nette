<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Postprocess;

use Closure as BaseClosure;
use OriPhpstan\Nette\Latte\Includes\RenderTimeCustoms;
use OriPhpstan\Nette\Latte\Runtime\Helpers;
use PhpParser\Node\Expr\Closure;
use function strtolower;
use function usort;

// One template's render-time filters or functions, resolved: [class, method, isContentAware, isStatic,
// stub]. Latte 2 files them under their lowercase name, so two spellings registered with different
// callables there are one name of no known signature.
/**
 * @phpstan-import-type OpenSite from RenderTimeCustoms
 */
final class RenderTimeCallableSet
{

	/** @var array<string, array{string, string, bool, bool, Closure|null}> */
	private array $entries = [];

	/** @var array<string, string> */
	private array $spellings = [];

	/** @var list<OpenSite> */
	private array $openSites;

	/** @var array<string, string> */
	private array $witnesses = [];

	/** @var array<string, string> */
	private array $late = [];

	/** @var array<string, list<array{array{string, string, bool, bool, Closure|null}, list<string>}>> */
	private array $variants = [];

	/** @var (BaseClosure(string): bool)|null */
	private ?BaseClosure $functionExists;

	private bool $caseSensitive;

	/** @var (BaseClosure(string): (array{certain: bool, reason: string|null}|null))|null */
	private ?BaseClosure $configuredAvailability;

	/**
	 * @param array<string, array{string, string, bool, bool, Closure|null}> $entries
	 * @param list<OpenSite> $openSites
	 * @param (BaseClosure(string): bool)|null $functionExists
	 * @param array<string, string> $witnesses
	 * @param array<string, string> $late
	 * @param (BaseClosure(string): (array{certain: bool, reason: string|null}|null))|null $configuredAvailability
	 * @param array<string, list<array{array{string, string, bool, bool, Closure|null}, list<string>}>> $variants
	 */
	public function __construct(
		array $entries,
		array $openSites,
		bool $caseSensitive,
		?BaseClosure $functionExists = null,
		array $witnesses = [],
		array $late = [],
		?BaseClosure $configuredAvailability = null,
		array $variants = []
	)
	{
		foreach ($variants as $name => $callables) {
			$key = $caseSensitive ? $name : strtolower($name);
			$this->variants[$key] = isset($this->variants[$key]) && $this->variants[$key] !== $callables
				? []
				: $callables;
		}

		$this->configuredAvailability = $configuredAvailability;
		foreach ($witnesses as $name => $witness) {
			$this->witnesses[$caseSensitive ? $name : strtolower($name)] ??= $witness;
		}

		foreach ($late as $name => $label) {
			$this->late[$caseSensitive ? $name : strtolower($name)] ??= $label;
		}

		$this->openSites = $openSites;
		$this->functionExists = $functionExists;
		$this->caseSensitive = $caseSensitive;
		foreach ($entries as $name => $entry) {
			$key = $caseSensitive ? $name : strtolower($name);
			$this->entries[$key] = isset($this->entries[$key]) && $this->entries[$key] !== $entry
				? [Helpers::class, 'untypedFilter', false, true, null]
				: $entry;
			$this->spellings[strtolower($name)] = $name;
		}
	}

	public static function none(): self
	{
		return new self([], [], false);
	}

	/**
	 * @return array{string, string, bool, bool, Closure|null}|null
	 */
	public function resolve(string $writtenName): ?array
	{
		return $this->entries[$this->caseSensitive ? $writtenName : strtolower($writtenName)] ?? null;
	}

	// The callables a name is registered with when the renderers reaching the template register different ones, each
	// with the renderers registering it: the call is checked against every one.

	/**
	 * @return list<array{array{string, string, bool, bool, Closure|null}, list<string>}>
	 */
	public function variants(string $writtenName): array
	{
		return $this->variants[$this->caseSensitive ? $writtenName : strtolower($writtenName)] ?? [];
	}

	public function registeredSpelling(string $writtenName): ?string
	{
		if (!$this->caseSensitive || isset($this->entries[$writtenName])) {
			return null;
		}

		return $this->spellings[strtolower($writtenName)] ?? null;
	}

	// The first site opening the set, for the possibly-unknown finding to name: ordered by what the message
	// names, so a line shift in the renderer never changes it.

	/**
	 * @return OpenSite|null
	 */
	public function firstOpenSite(): ?array
	{
		$sites = $this->openSites;
		usort(
			$sites,
			static fn (array $a, array $b): int => [$a['class'], $a['method'], $a['reason']] <=> [$b['class'], $b['method'], $b['reason']],
		);

		return $sites[0] ?? null;
	}

	// Why a registered name may still be missing in this template: some render reaching it does not register it.
	public function witness(string $writtenName): ?string
	{
		return $this->witnesses[$this->caseSensitive ? $writtenName : strtolower($writtenName)] ?? null;
	}

	// The render registering a name only after rendering this template, when no render registers it before.
	public function lateRegistration(string $writtenName): ?string
	{
		return $this->late[$this->caseSensitive ? $writtenName : strtolower($writtenName)] ?? null;
	}

	/**
	 * @return array{certain: bool, reason: string|null}|null
	 */
	public function configuredAvailability(string $name): ?array
	{
		return $this->configuredAvailability === null ? null : ($this->configuredAvailability)($name);
	}

	public function hasFunction(string $name): bool
	{
		return $this->functionExists !== null && ($this->functionExists)($name);
	}

}
