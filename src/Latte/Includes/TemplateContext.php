<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use function array_intersect_key;
use function ksort;
use function serialize;
use function sha1;
use function strcmp;
use function usort;

final class TemplateContext
{

	/** @var array<string, string> */
	private array $vars;

	/** @var list<string> */
	private array $chain;

	/**
	 * Which source contributed each variable's type, for the debug dump; never part of `canonicalHash()`, contexts
	 * differing only in it are one context.
	 *
	 * @var array<string, string>
	 */
	private array $provenance;

	/**
	 * Variables the renderers assign on some paths only, each with why it might not be defined.
	 *
	 * @var array<string, string>
	 */
	private array $maybe;

	/**
	 * Variables the renderers assign only after the render.
	 *
	 * @var array<string, string>
	 */
	private array $late;

	/**
	 * Why the variable set is not known completely.
	 */
	private ?string $open;

	/**
	 * @param array<string, string> $vars
	 * @param list<string> $chain
	 * @param array<string, string> $provenance
	 * @param array<string, string> $maybe
	 * @param array<string, string> $late
	 */
	public function __construct(
		array $vars,
		array $chain,
		array $provenance = [],
		array $maybe = [],
		array $late = [],
		?string $open = null
	)
	{
		ksort($vars);
		ksort($maybe);
		ksort($late);
		$this->vars = $vars;
		$this->chain = $chain;
		$this->provenance = $provenance;
		$this->maybe = $maybe;
		$this->late = $late;
		$this->open = $open;
	}

	/**
	 * @param array<string, string> $vars
	 * @param array<string, string> $provenance
	 */
	public static function root(array $vars, array $provenance = []): self
	{
		return new self($vars, [], $provenance);
	}

	/**
	 * @return array<string, string>
	 */
	public function getVars(): array
	{
		return $this->vars;
	}

	/**
	 * @return list<string>
	 */
	public function getChain(): array
	{
		return $this->chain;
	}

	/**
	 * @return array<string, string>
	 */
	public function getProvenance(): array
	{
		return $this->provenance;
	}

	/**
	 * @return array<string, string>
	 */
	public function getMaybe(): array
	{
		return $this->maybe;
	}

	/**
	 * @return array<string, string>
	 */
	public function getLate(): array
	{
		return $this->late;
	}

	public function getOpen(): ?string
	{
		return $this->open;
	}

	/**
	 * The context with only the given variables, a set known completely.
	 *
	 * @param array<string, true> $names
	 */
	public function restrictedTo(array $names): self
	{
		return new self(
			array_intersect_key($this->vars, $names),
			$this->chain,
			array_intersect_key($this->provenance, $names),
			array_intersect_key($this->maybe, $names),
			array_intersect_key($this->late, $names),
		);
	}

	public function canonicalHash(): string
	{
		return $this->maybe === [] && $this->late === [] && $this->open === null
			? sha1(serialize($this->vars))
			: sha1(serialize([$this->vars, $this->maybe, $this->late, $this->open]));
	}

	/**
	 * Sorts in the clone-index order `DeclarationInjector::cloneMainPerContext()` assigns.
	 *
	 * @param list<self> $contexts
	 * @return list<self>
	 */
	public static function sortByHash(array $contexts): array
	{
		// strcmp(), not <=>, which compares numeric-looking hex digests numerically.
		usort($contexts, static fn (self $a, self $b): int => strcmp($a->canonicalHash(), $b->canonicalHash()));

		return $contexts;
	}

}
