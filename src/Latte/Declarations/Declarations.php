<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Declarations;

final class Declarations
{

	private ?string $templateTypeClass;

	private ?int $templateTypeLine;

	/** @var array<string, string> */
	private array $headerVarTypes;

	/** @var array<string, int> */
	private array $headerVarTypeLines;

	/** @var array<int, array{string, string, int}> */
	private array $midFileVarTypes;

	/** @var array<int, array{string, string, int}> */
	private array $typedVars;

	/** @var array<int, array{string, string, int}> */
	private array $typedDefaults;

	/** @var array<int, array{string|null, string, string|null, int}>|null */
	private ?array $parameters;

	/** @var array<string, array<int, array{string|null, string}>> */
	private array $defineParams;

	/** @var array<string, array<string, true>> */
	private array $defineParamDefaults;

	/** @var list<VarTypePlacement> */
	private array $varTypePlacements;

	/**
	 * @param array<string, string> $headerVarTypes
	 * @param array<string, int> $headerVarTypeLines
	 * @param array<int, array{string, string, int}> $midFileVarTypes
	 * @param array<int, array{string, string, int}> $typedVars
	 * @param array<int, array{string, string, int}> $typedDefaults
	 * @param array<int, array{string|null, string, string|null, int}>|null $parameters
	 * @param array<string, array<int, array{string|null, string}>> $defineParams
	 * @param array<string, array<string, true>> $defineParamDefaults
	 * @param list<VarTypePlacement> $varTypePlacements
	 */
	public function __construct(
		?string $templateTypeClass,
		?int $templateTypeLine,
		array $headerVarTypes,
		array $headerVarTypeLines,
		array $midFileVarTypes,
		array $typedVars,
		array $typedDefaults,
		?array $parameters,
		array $defineParams,
		array $defineParamDefaults,
		array $varTypePlacements
	)
	{
		$this->templateTypeClass = $templateTypeClass;
		$this->templateTypeLine = $templateTypeLine;
		$this->headerVarTypes = $headerVarTypes;
		$this->headerVarTypeLines = $headerVarTypeLines;
		$this->midFileVarTypes = $midFileVarTypes;
		$this->typedVars = $typedVars;
		$this->typedDefaults = $typedDefaults;
		$this->parameters = $parameters;
		$this->defineParams = $defineParams;
		$this->defineParamDefaults = $defineParamDefaults;
		$this->varTypePlacements = $varTypePlacements;
	}

	/**
	 * The mid-file {varType} tags; a header one and one at the top level of a {block}/{define} body declare an incoming
	 * variable and are not here.
	 *
	 * @return list<VarTypePlacement>
	 */
	public function getVarTypePlacements(): array
	{
		return $this->varTypePlacements;
	}

	public function getTemplateTypeClass(): ?string
	{
		return $this->templateTypeClass;
	}

	public function getTemplateTypeLine(): ?int
	{
		return $this->templateTypeLine;
	}

	/**
	 * @return array<string, string>
	 */
	public function getHeaderVarTypes(): array
	{
		return $this->headerVarTypes;
	}

	/**
	 * @return array<string, int>
	 */
	public function getHeaderVarTypeLines(): array
	{
		return $this->headerVarTypeLines;
	}

	/**
	 * @return array<int, array{string, string, int}>
	 */
	public function getMidFileVarTypes(): array
	{
		return $this->midFileVarTypes;
	}

	/**
	 * @return array<int, array{string, string, int}>
	 */
	public function getTypedVars(): array
	{
		return $this->typedVars;
	}

	/**
	 * @return array<int, array{string, string, int}>
	 */
	public function getTypedDefaults(): array
	{
		return $this->typedDefaults;
	}

	/**
	 * @return array<int, array{string|null, string, string|null, int}>|null
	 */
	public function getParameters(): ?array
	{
		return $this->parameters;
	}

	/**
	 * @return array<string, true>|null the names `{parameters}` declares, the only variables Latte extracts into main()
	 */
	public function getParameterNames(): ?array
	{
		if ($this->parameters === null) {
			return null;
		}

		$names = [];
		foreach ($this->parameters as [, $name]) {
			$names[$name] = true;
		}

		return $names;
	}

	/**
	 * @return array<string, array<int, array{string|null, string}>>
	 */
	public function getDefineParams(): array
	{
		return $this->defineParams;
	}

	/**
	 * @return array<string, array<string, true>> block name => names of its parameters with a default, optional at the call site
	 */
	public function getDefineParamDefaults(): array
	{
		return $this->defineParamDefaults;
	}

}
