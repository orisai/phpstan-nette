<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

final class DeclaredVarsResolver
{

	private TemplateEdgeIndex $edgeIndex;

	/** @var array<string, array{vars: array<string, string>, provenance: array<string, string>}> */
	private array $cache = [];

	/** @var array<string, array<string, array<string, string>>> */
	private array $blockCache = [];

	public function __construct(TemplateEdgeIndex $edgeIndex)
	{
		$this->edgeIndex = $edgeIndex;
	}

	/**
	 * @return array<string, string>
	 */
	public function forFile(?string $absoluteFile): array
	{
		return $this->resolve($absoluteFile)['vars'];
	}

	/**
	 * @return array<string, string> variable => where its declared type came from
	 */
	public function provenanceForFile(?string $absoluteFile): array
	{
		return $this->resolve($absoluteFile)['provenance'];
	}

	/**
	 * The `{varType}`s at a block/define body's own top level; its params are in `Declarations::getDefineParams()`.
	 *
	 * @return array<string, string>
	 */
	public function forBlock(string $absoluteFile, string $blockName): array
	{
		if (!isset($this->blockCache[$absoluteFile])) {
			$this->blockCache[$absoluteFile] = $this->edgeIndex->factsFor($absoluteFile)->getBlockDeclaredVars();
		}

		return $this->blockCache[$absoluteFile][$blockName] ?? [];
	}

	/**
	 * @return array{vars: array<string, string>, provenance: array<string, string>}
	 */
	private function resolve(?string $absoluteFile): array
	{
		if ($absoluteFile === null) {
			return ['vars' => [], 'provenance' => []];
		}

		if (isset($this->cache[$absoluteFile])) {
			return $this->cache[$absoluteFile];
		}

		$declarations = $this->edgeIndex->declarationsFor($absoluteFile);
		$vars = [];
		$provenance = [];

		$templateTypeClass = $declarations->getTemplateTypeClass();
		// An unknown class is reported by DeclarationInjector for the declaring file only; here it gives no declared vars.
		$properties = $templateTypeClass === null
			? null
			: $this->edgeIndex->getTemplateClassProperties()->of($templateTypeClass);
		foreach ($properties ?? [] as $name => $type) {
			$vars[$name] = $type;
			$provenance[$name] = 'declared:templateType';
		}

		$headerVarTypeLines = $declarations->getHeaderVarTypeLines();
		foreach ($declarations->getHeaderVarTypes() as $name => $type) {
			$vars[$name] = $type;
			$provenance[$name] = 'declared:varType@' . ($headerVarTypeLines[$name] ?? '?');
		}

		$parameters = $declarations->getParameters();
		if ($parameters !== null) {
			foreach ($parameters as $parameter) {
				[$type, $name] = $parameter;
				$vars[$name] = $type ?? 'mixed';
				$provenance[$name] = 'declared:parameters@' . $parameter[3];
			}
		}

		return $this->cache[$absoluteFile] = ['vars' => $vars, 'provenance' => $provenance];
	}

}
