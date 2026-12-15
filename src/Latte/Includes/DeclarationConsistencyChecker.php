<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Declarations\Declarations;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Type\VerbosityLevel;
use Throwable;
use function array_key_exists;
use function array_merge;
use function sprintf;

/**
 * Compares a template's native declarations (a `{define}` param type, a `{templateType}` property type) with its
 * own `{varType}` overrides of them.
 */
final class DeclarationConsistencyChecker
{

	private TemplateEdgeIndex $index;

	private TypeStringResolver $typeStringResolver;

	private bool $allowNarrowingOverride;

	public function __construct(
		TemplateEdgeIndex $index,
		TypeStringResolver $typeStringResolver,
		bool $allowNarrowingOverride
	)
	{
		$this->index = $index;
		$this->typeStringResolver = $typeStringResolver;
		$this->allowNarrowingOverride = $allowNarrowingOverride;
	}

	/**
	 * @param Declarations $declarations the declarations the caller scanned of the file
	 * @return list<Diagnostic>
	 */
	public function check(Declarations $declarations, string $absoluteFile, string $projectRelativePath): array
	{
		return array_merge(
			$this->checkFile($declarations, $projectRelativePath),
			$this->checkBlocks($declarations, $absoluteFile, $projectRelativePath),
		);
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function checkFile(Declarations $declarations, string $projectRelativePath): array
	{
		$templateTypeClass = $declarations->getTemplateTypeClass();
		// An unknown class is reported by DeclarationInjector only.
		$nativeTypes = $templateTypeClass === null
			? null
			: $this->index->getTemplateClassProperties()->of($templateTypeClass);
		if ($nativeTypes === null) {
			return [];
		}

		$overrideLines = $declarations->getHeaderVarTypeLines();

		$diagnostics = [];
		foreach ($declarations->getHeaderVarTypes() as $name => $overrideType) {
			if (!array_key_exists($name, $overrideLines)) {
				continue; // @codeCoverageIgnore the scanners record a varType's line with its type
			}

			// A `mixed` property is indistinguishable from an untyped one, which has no native type to override.
			if (!array_key_exists($name, $nativeTypes) || $nativeTypes[$name] === 'mixed') {
				continue;
			}

			$diagnostics = array_merge(
				$diagnostics,
				$this->compare($name, $nativeTypes[$name], $overrideType, $overrideLines[$name], $projectRelativePath),
			);
		}

		return $diagnostics;
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function checkBlocks(Declarations $declarations, string $absoluteFile, string $projectRelativePath): array
	{
		$facts = $this->index->factsFor($absoluteFile);
		$blockDeclaredVars = $facts->getBlockDeclaredVars();
		$blockDeclaredVarLines = $facts->getBlockDeclaredVarLines();
		$defineParams = $declarations->getDefineParams();

		$diagnostics = [];
		foreach ($blockDeclaredVars as $blockName => $overrides) {
			$nativeTypes = [];
			foreach ($defineParams[$blockName] ?? [] as [$type, $paramName]) {
				$nativeTypes[$paramName] = $type;
			}

			$lines = $blockDeclaredVarLines[$blockName] ?? [];
			$targetLabel = $projectRelativePath . '#' . $blockName;

			foreach ($overrides as $varName => $overrideType) {
				// For an untyped param the varType is the param's only type, not an override.
				if (!array_key_exists($varName, $nativeTypes) || $nativeTypes[$varName] === null) {
					continue;
				}

				if (!array_key_exists($varName, $lines)) {
					continue; // @codeCoverageIgnore the extractors record a varType's line with its type
				}

				$diagnostics = array_merge(
					$diagnostics,
					$this->compare($varName, $nativeTypes[$varName], $overrideType, $lines[$varName], $targetLabel),
				);
			}
		}

		return $diagnostics;
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function compare(
		string $name,
		string $nativeType,
		string $overrideType,
		int $line,
		string $targetLabel
	): array
	{
		try {
			$native = $this->typeStringResolver->resolve($nativeType);
		} catch (Throwable $e) {
			return [];
		}

		try {
			$override = $this->typeStringResolver->resolve($overrideType);
		} catch (Throwable $e) {
			return [];
		}

		if ($native->equals($override)) {
			return [
				new Diagnostic(
					'orisai.nette.latte.duplicateDeclaration',
					sprintf(
						"Variable \$%s in '%s' is declared as %s both natively and via {varType}.",
						$name,
						$targetLabel,
						$overrideType,
					),
					$line,
					'The {varType} is redundant.',
				),
			];
		}

		if ($native->isSuperTypeOf($override)->yes()) {
			if ($this->allowNarrowingOverride) {
				return [];
			}

			return [
				new Diagnostic(
					'orisai.nette.latte.narrowingOverride',
					sprintf(
						"Variable \$%s in '%s' is narrowed via {varType} from its native type %s to %s.",
						$name,
						$targetLabel,
						$native->describe(VerbosityLevel::precise()),
						$overrideType,
					),
					$line,
				),
			];
		}

		return [
			new Diagnostic(
				'orisai.nette.latte.impossibleOverride',
				sprintf(
					"Variable \$%s in '%s' is declared via {varType} as %s, which is incompatible with its native type %s.",
					$name,
					$targetLabel,
					$overrideType,
					$native->describe(VerbosityLevel::precise()),
				),
				$line,
			),
		];
	}

}
