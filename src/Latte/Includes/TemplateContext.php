<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use function array_intersect_key;
use function ksort;

final class TemplateContext
{

	/** @var array<string, string> */
	private array $vars;

	/** @var list<string> */
	private array $chain;

	/**
	 * Which source contributed each variable's type, for the debug dump.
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
	 * Variables whose type is the union of several ways' types, the analysis's union rather than an author's.
	 *
	 * @var array<string, true>
	 */
	private array $joined;

	/**
	 * The include sites leaving a possibly undefined variable out: includer, line, the site's target.
	 *
	 * @var array<string, list<array{string, int, string}>>
	 */
	private array $omitted;

	/**
	 * The classes whose object a variable naming the renderer is; null where a way gives it another value.
	 *
	 * @var array<string, list<string>|null>
	 */
	private array $renderers;

	/**
	 * @param array<string, string> $vars
	 * @param list<string> $chain
	 * @param array<string, string> $provenance
	 * @param array<string, string> $maybe
	 * @param array<string, string> $late
	 * @param array<string, true> $joined
	 * @param array<string, list<array{string, int, string}>> $omitted
	 * @param array<string, list<string>|null> $renderers
	 */
	public function __construct(
		array $vars,
		array $chain,
		array $provenance = [],
		array $maybe = [],
		array $late = [],
		?string $open = null,
		array $joined = [],
		array $omitted = [],
		array $renderers = []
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
		$this->joined = $joined;
		$this->omitted = $omitted;
		$this->renderers = $renderers;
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
	 * @return array<string, true>
	 */
	public function getJoined(): array
	{
		return $this->joined;
	}

	/**
	 * @return array<string, list<array{string, int, string}>> variable => includer, line and target of each include
	 *   site leaving it out
	 */
	public function getOmitted(): array
	{
		return $this->omitted;
	}

	/**
	 * @return array<string, list<string>|null> variable naming the renderer => the classes its object is of, null where
	 *   a way reaching the template gives it another value
	 */
	public function getRenderers(): array
	{
		return $this->renderers;
	}

	/**
	 * @param array<string, string> $vars
	 */
	public function withVars(array $vars): self
	{
		return new self(
			$vars,
			$this->chain,
			$this->provenance,
			$this->maybe,
			$this->late,
			$this->open,
			$this->joined,
			$this->omitted,
			$this->renderers,
		);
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
			null,
			array_intersect_key($this->joined, $names),
			array_intersect_key($this->omitted, $names),
			array_intersect_key($this->renderers, $names),
		);
	}

}
