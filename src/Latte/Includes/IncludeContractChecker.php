<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use OriPhpstan\Nette\Latte\Compile\Diagnostic;
use OriPhpstan\Nette\Latte\Version\ShapeFamily;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Type\VerbosityLevel;
use Throwable;
use function array_key_exists;
use function array_keys;
use function array_merge;
use function basename;
use function count;
use function file_exists;
use function in_array;
use function preg_match;
use function sprintf;
use function strpos;
use function strtr;

final class IncludeContractChecker
{

	public const MISMATCH = 'orisai.nette.latte.includeTypeMismatch';

	private const POSSIBLE = [
		'orisai.nette.latte.unknownInclude' => 'orisai.nette.latte.possiblyUnknownInclude',
		'orisai.nette.latte.unknownBlock' => 'orisai.nette.latte.possiblyUnknownBlock',
		'orisai.nette.latte.includeMissingVariable' => 'orisai.nette.latte.includePossiblyMissingVariable',
	];

	private const POSSIBLE_WORDING = [
		' does not exist.' => ' might not exist.',
		' is not reachable from ' => ' might not be reachable from ',
		' that is not provided and has no default.' => ' that might not be provided.',
	];

	private const DYNAMIC_EXTENDS_TAGS = ['extends', 'layout'];

	/**
	 * The tags whose block form compiles to the same `renderBlock()` dispatch.
	 */
	private const STATIC_BLOCK_TAGS = ['include', 'embed'];

	private TemplateEdgeIndex $index;

	private LatteUniverse $universe;

	private ContextResolver $contextResolver;

	private TypeStringResolver $typeStringResolver;

	private ArgTyper $argTyper;

	private DeclaredVarsResolver $declaredVarsResolver;

	private CapturedOverlay $capturedOverlay;

	private bool $includeIsolation;

	/** @var array<string, string>|null */
	private ?array $relativeToAbsolute = null;

	public function __construct(
		TemplateEdgeIndex $index,
		LatteUniverse $universe,
		ContextResolver $contextResolver,
		TypeStringResolver $typeStringResolver,
		CapturedOverlay $capturedOverlay,
		bool $includeIsolation = false
	)
	{
		$this->index = $index;
		$this->universe = $universe;
		$this->contextResolver = $contextResolver;
		$this->typeStringResolver = $typeStringResolver;
		$this->argTyper = new ArgTyper($index->getAdapterAccessor(), $index->getTemplateClassProperties());
		$this->declaredVarsResolver = new DeclaredVarsResolver($index);
		$this->capturedOverlay = $capturedOverlay;
		$this->includeIsolation = $includeIsolation;
	}

	/**
	 * @param array<string, array<int, true>> $guardedBlocks
	 * @return list<Diagnostic>
	 */
	public function check(string $projectRelativePath, TemplateContext $context, array $guardedBlocks = []): array
	{
		$diagnostics = [];

		foreach ($this->index->outgoingSites($projectRelativePath) as $site) {
			foreach ($this->checkSite($projectRelativePath, $site, $context, $guardedBlocks) as $diagnostic) {
				$diagnostics[] = $diagnostic;
			}
		}

		foreach ($this->contextResolver->cutCycleEdges() as $cut) {
			if ($cut['includer'] !== $projectRelativePath) {
				continue;
			}

			$diagnostics[] = new Diagnostic(
				'orisai.nette.latte.includeCycle',
				sprintf(
					"Include cycle detected: '%s' includes '%s', which cycles back to an includer already being resolved.",
					$projectRelativePath,
					$cut['target'],
				),
				$cut['latteLine'],
			);
		}

		return $diagnostics;
	}

	/**
	 * Whether check() reports the value the site passes under the name, as of a type the target does not declare.
	 */
	public function reportsMismatch(string $projectRelativePath, IncludeTarget $site, string $name): bool
	{
		$context = $this->contextResolver->contextFor($projectRelativePath);
		foreach ($this->checkDeclaredVars($projectRelativePath, $site, $context) as $diagnostic) {
			if (
				$diagnostic->getIdentifier() === self::MISMATCH
				&& strpos($diagnostic->getMessage(), 'Variable $' . $name . ' ') === 0
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, array<int, true>> $guardedBlocks
	 * @return list<Diagnostic>
	 */
	private function checkSite(
		string $projectRelativePath,
		IncludeTarget $site,
		TemplateContext $context,
		array $guardedBlocks
	): array
	{
		if ($site->getKind() === IncludeTarget::KIND_DYNAMIC) {
			return $this->checkDynamic($projectRelativePath, $site, $context, $guardedBlocks);
		}

		if ($site->getKind() === IncludeTarget::KIND_STATIC_BLOCK) {
			return array_merge(
				isset($guardedBlocks[$site->getRawTarget()][$site->getLatteLine()])
					? []
					: $this->checkStaticBlock($projectRelativePath, $site),
				$this->checkBlockDeclaredVars($projectRelativePath, $site, $context),
			);
		}

		if ($site->getKind() === IncludeTarget::KIND_PARENT_BLOCK) {
			return $this->checkParentBlock($projectRelativePath, $site);
		}

		if ($this->index->headerFile($site) === null) {
			return [
				new Diagnostic(
					'orisai.nette.latte.unknownInclude',
					$this->unknownIncludeMessage($site),
					$site->getLatteLine(),
					$this->writtenExpressionTip($site),
				),
			];
		}

		if ($site->getBlock() !== null) {
			return array_merge(
				$this->checkDeclaredVars($projectRelativePath, $site, $context),
				$this->checkBlockFrom($projectRelativePath, $site, $context),
			);
		}

		return $this->checkDeclaredVars($projectRelativePath, $site, $context);
	}

	/**
	 * Checks `{include block from file}`: the block of a new template of the file, whatever includes or extends the
	 * includer.
	 *
	 * @return list<Diagnostic>
	 */
	private function checkBlockFrom(string $projectRelativePath, IncludeTarget $site, TemplateContext $context): array
	{
		$targetRel = (string) $site->getResolvedPath();
		$blockName = (string) $site->getBlock();
		$table = $this->index->fileBlockOrigins($targetRel);
		$origins = $table['origins'][$blockName] ?? [];
		if ($origins !== []) {
			return $this->checkBlockContract($projectRelativePath, $site, $context, $blockName, $origins, false);
		}

		if ($table['open']) {
			return [
				new Diagnostic(
					'orisai.nette.latte.possiblyUnknownBlock',
					sprintf("Block '%s' might not exist.", $blockName),
					$site->getLatteLine(),
					sprintf(
						"It is not reachable from '%s', which takes blocks from a template known only at runtime.",
						$targetRel,
					),
				),
			];
		}

		return [
			new Diagnostic(
				'orisai.nette.latte.unknownBlock',
				sprintf("Block '%s' is not reachable from '%s'.", $blockName, $targetRel),
				$site->getLatteLine(),
			),
		];
	}

	/**
	 * Latte 2 takes an expression without parentheses, spaces and quotes for text.
	 */
	private function writtenExpressionTip(IncludeTarget $site): ?string
	{
		$target = $site->getRawTarget();

		return $site->getPatterns() === []
			&& $this->index->getAdapterAccessor()->get()->family()->latteLine === ShapeFamily::LATTE_2
			&& preg_match('~^(?!.*\.latte$)[\w\\\\]+(?:::|\(|\\\\)[^/]*$~D', $target) === 1
				? sprintf(
					'Latte 2 reads the target as text. Write it in parentheses to have it evaluated: {%s (%s)}.',
					$site->getTag(),
					$target,
				)
				: null;
	}

	private function unknownIncludeMessage(IncludeTarget $site): string
	{
		$resolvedPath = (string) $site->getResolvedPath();
		$absolute = $this->universe->projectRoot() . '/' . $resolvedPath;

		if (file_exists($absolute) && $this->universe->isExcluded($absolute)) {
			return sprintf("Include target '%s' is excluded from the analysis.", $resolvedPath);
		}

		if (file_exists($absolute)) {
			return sprintf("Include target '%s' exists but is not a .latte file.", $resolvedPath);
		}

		return sprintf("Include target '%s' does not exist.", $resolvedPath);
	}

	/**
	 * Checks a computed target against each of the templates it may name, where they are all known.
	 *
	 * @param array<string, array<int, true>> $guardedBlocks
	 * @return list<Diagnostic>
	 */
	private function checkDynamic(
		string $projectRelativePath,
		IncludeTarget $site,
		TemplateContext $context,
		array $guardedBlocks
	): array
	{
		$targets = $this->index->knownTargets($projectRelativePath, $site);
		if ($targets === null) {
			return [$this->dynamicDiagnostic($site)];
		}

		$diagnostics = [];
		foreach ($targets as $target) {
			$possible = $site->possiblyTo($target);
			$found = $this->checkSite($projectRelativePath, $possible, $context, $guardedBlocks);
			$diagnostics = [...$diagnostics, ...self::asPossible($found)];
		}

		return $diagnostics;
	}

	/**
	 * The findings of a target the tag only may render; of a type it does not take nothing is said.
	 *
	 * @param list<Diagnostic> $diagnostics
	 * @return list<Diagnostic>
	 */
	private static function asPossible(array $diagnostics): array
	{
		$possible = [];
		foreach ($diagnostics as $diagnostic) {
			$identifier = self::POSSIBLE[$diagnostic->getIdentifier()] ?? null;
			if ($identifier !== null) {
				$possible[] = new Diagnostic(
					$identifier,
					strtr($diagnostic->getMessage(), self::POSSIBLE_WORDING),
					$diagnostic->getLatteLine(),
					'The target is computed: this is one of those it may be.',
				);
			} elseif (in_array($diagnostic->getIdentifier(), self::POSSIBLE, true)) {
				$possible[] = $diagnostic;
			}
		}

		return $possible;
	}

	private function dynamicDiagnostic(IncludeTarget $site): Diagnostic
	{
		$isExtends = in_array($site->getTag(), self::DYNAMIC_EXTENDS_TAGS, true);

		return new Diagnostic(
			$isExtends ? 'orisai.nette.latte.dynamicExtends' : 'orisai.nette.latte.dynamicInclude',
			'Include target cannot be determined statically.',
			$site->getLatteLine(),
		);
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function checkStaticBlock(string $projectRelativePath, IncludeTarget $site): array
	{
		if (
			!in_array($site->getTag(), self::STATIC_BLOCK_TAGS, true)
			|| in_array($site->getRawTarget(), $this->index->reachableBlockNames($projectRelativePath), true)
		) {
			return [];
		}

		// Discovery edges close neither case: the store does not know every renderer, nor every extender of a layout.
		$basename = basename($projectRelativePath);
		$unreached = $this->index->incomingEdges($projectRelativePath) === [];
		$openLayout = $this->index->openLayout($projectRelativePath);
		if ($unreached || $basename[0] === '@' || $openLayout !== null) {
			return [
				new Diagnostic(
					'orisai.nette.latte.possiblyUnknownBlock',
					sprintf("Block '%s' might not exist.", $site->getRawTarget()),
					$site->getLatteLine(),
					sprintf(
						"It is not reachable from '%s', and %s.",
						$projectRelativePath,
						$openLayout ?? ($unreached
							? 'no include, layout or renderer reaches the template, so the template rendering it is unknown'
							: 'a layout gets blocks from the templates extending it, which are not all known'),
					),
				),
			];
		}

		return [
			new Diagnostic(
				'orisai.nette.latte.unknownBlock',
				sprintf(
					"Block '%s' is not reachable from '%s'.",
					$site->getRawTarget(),
					$projectRelativePath,
				),
				$site->getLatteLine(),
			),
		];
	}

	/**
	 * Checks `{include parent}`: a block of the name of the enclosing one, of a layout or an imported template.
	 *
	 * @return list<Diagnostic>
	 */
	private function checkParentBlock(string $projectRelativePath, IncludeTarget $site): array
	{
		$parents = $this->index->parentBlockOrigins($projectRelativePath, $site->getRawTarget());
		if ($parents['origins'] !== []) {
			return [];
		}

		$unreached = $this->index->incomingEdges($projectRelativePath) === [];
		if (!$parents['open'] && !$unreached) {
			return [
				new Diagnostic(
					'orisai.nette.latte.unknownBlock',
					sprintf(
						"Block '%s' of '%s' has no parent: no layout or imported template defines it.",
						$site->getRawTarget(),
						$projectRelativePath,
					),
					$site->getLatteLine(),
				),
			];
		}

		return [
			new Diagnostic(
				'orisai.nette.latte.possiblyUnknownBlock',
				sprintf("Block '%s' might have no parent.", $site->getRawTarget()),
				$site->getLatteLine(),
				sprintf(
					"No layout or imported template of '%s' defines it, and %s.",
					$projectRelativePath,
					$parents['open']
						? 'it takes blocks from a template known only at runtime'
						: 'no include, layout or renderer reaches the template, so the template rendering it is unknown',
				),
			),
		];
	}

	/**
	 * Checks a block include against the input contract of the block found by name, as `checkDeclaredVars()` does for
	 * a file; `checkStaticBlock()` checks that the block exists.
	 *
	 * @return list<Diagnostic>
	 */
	private function checkBlockDeclaredVars(
		string $projectRelativePath,
		IncludeTarget $site,
		TemplateContext $context
	): array
	{
		$blockName = $site->getRawTarget();

		// A block defined in more than one file has no single contract; checkBlockContract() checks none.
		$origins = $this->index->reachableBlockOrigins($projectRelativePath)[$blockName] ?? [];

		return $this->checkBlockContract($projectRelativePath, $site, $context, $blockName, $origins, true);
	}

	/**
	 * @param list<string> $origins
	 * @return list<Diagnostic>
	 */
	private function checkBlockContract(
		string $projectRelativePath,
		IncludeTarget $site,
		TemplateContext $context,
		string $blockName,
		array $origins,
		bool $local
	): array
	{
		if (count($origins) !== 1) {
			return [];
		}

		$targetRel = $origins[0];
		$targetAbsolute = $this->absoluteFor($targetRel);
		if ($targetAbsolute === null) {
			return []; // @codeCoverageIgnore a block origin is a file the edge index read
		}

		$resolved = $this->blockContract(
			$targetAbsolute,
			$blockName,
			$site,
			$local && $targetRel === $projectRelativePath,
		);
		if ($resolved['contract'] === []) {
			return [];
		}

		$targetLabel = $targetRel . '#' . $blockName;

		$diagnostics = [];
		foreach ($resolved['contract'] as $name => $declaredType) {
			$missingExempt = in_array($name, $resolved['missingExempt'], true) ? [$name] : [];

			$diagnostics = array_merge(
				$diagnostics,
				$this->checkDeclaredVar(
					$projectRelativePath,
					$site,
					$context,
					$name,
					$declaredType,
					$missingExempt,
					$targetLabel,
					$resolved['ownParamNames'],
				),
			);
		}

		return $diagnostics;
	}

	/**
	 * A block's contract: its own params without a default and the `{varType}`s at its body's top level, which win a
	 * name declared both ways.
	 *
	 * @return array{contract: array<string, string>, missingExempt: list<string>, ownParamNames: list<string>} `missingExempt`: names not reported as missing
	 */
	private function blockContract(string $absoluteFile, string $blockName, IncludeTarget $site, bool $sameFile): array
	{
		$declarations = $this->index->declarationsFor($absoluteFile);
		$ownParams = $declarations->getDefineParams()[$blockName] ?? [];
		$paramDefaults = $declarations->getDefineParamDefaults()[$blockName] ?? [];

		$paramContract = [];
		$ownParamNames = [];
		foreach ($ownParams as [$type, $name]) {
			$ownParamNames[] = $name;
			if (isset($paramDefaults[$name])) {
				continue;
			}

			$paramContract[$name] = $type ?? 'mixed';
		}

		$bodyVarTypes = $this->declaredVarsResolver->forBlock($absoluteFile, $blockName);
		$contract = array_merge($paramContract, $bodyVarTypes);

		// Dropped after the merge, which would re-add a param that also has a body varType.
		if ($paramContract !== [] && $this->argTyper->hasPositionalArgs($site)) {
			foreach (array_keys($paramContract) as $name) {
				unset($contract[$name]);
			}
		}

		// A same-file param-less block also gets the includer's ambient locals, which the analysis does not see.
		$missingExempt = $sameFile && $ownParams === [] ? array_keys($bodyVarTypes) : [];

		return ['contract' => $contract, 'missingExempt' => $missingExempt, 'ownParamNames' => $ownParamNames];
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function checkDeclaredVars(
		string $projectRelativePath,
		IncludeTarget $site,
		TemplateContext $context
	): array
	{
		$resolvedPath = $site->getResolvedPath();
		if ($resolvedPath === null) {
			return []; // @codeCoverageIgnore checkSite() asks only for a target headerFile() found
		}

		$targetAbsolute = $this->absoluteFor($resolvedPath);
		if ($targetAbsolute === null) {
			return []; // @codeCoverageIgnore checkSite() asks only for a target headerFile() found
		}

		$declaredVars = $this->declaredVarsResolver->forFile($targetAbsolute);
		if ($declaredVars === []) {
			return [];
		}

		$defaultNames = $this->defaultNamesFor($targetAbsolute);

		$diagnostics = [];
		foreach ($declaredVars as $name => $declaredType) {
			$diagnostics = array_merge(
				$diagnostics,
				$this->checkDeclaredVar(
					$projectRelativePath,
					$site,
					$context,
					$name,
					$declaredType,
					$defaultNames,
					$resolvedPath,
				),
			);
		}

		return $diagnostics;
	}

	/**
	 * @param list<string> $defaultNames names not reported as missing
	 * @param list<string> $ownParamNames a block target's own params, which restrict what its arguments provide
	 * @return list<Diagnostic>
	 */
	private function checkDeclaredVar(
		string $projectRelativePath,
		IncludeTarget $site,
		TemplateContext $context,
		string $name,
		string $declaredType,
		array $defaultNames,
		string $targetPath,
		array $ownParamNames = []
	): array
	{
		$includerAbsolute = $this->absoluteFor($projectRelativePath);

		if ($includerAbsolute !== null) {
			$context = EdgeScope::includerContext($site, $context, $this->index->declarationsFor($includerAbsolute));
		}

		$scope = EdgeScope::resolve(
			$site,
			$context,
			$this->argTyper,
			fn (): array => $this->includerTopLevelVars($projectRelativePath),
			$this->includeIsolation,
		);

		$scopeVars = $scope['vars'];
		$namedKeys = $scope['namedKeys'];
		$scopeMaybe = $scope['maybe'];
		$opener = $scope['opener'];
		if ($ownParamNames !== [] && !in_array($name, $ownParamNames, true)) {
			$scopeMaybe = [];
			$opener = null;
		}

		// A block with own params does not extract the other named args; the ambient value of the name stays.
		if ($ownParamNames !== []) {
			$ambientVars = $context->getVars();
			foreach ($namedKeys as $extraName => $extraType) {
				if (in_array($extraName, $ownParamNames, true)) {
					continue;
				}

				if (array_key_exists($extraName, $ambientVars)) {
					$scopeVars[$extraName] = $ambientVars[$extraName];
				} else {
					unset($scopeVars[$extraName]);
				}

				unset($namedKeys[$extraName]);
			}
		}

		$vars = $scopeVars;
		if ($includerAbsolute !== null) {
			$vars = $this->capturedOverlay->overlay(
				$scopeVars,
				$namedKeys,
				$projectRelativePath,
				$includerAbsolute,
				$site->getLatteLine(),
				$site->getRawTarget(),
			)['vars'];
		}

		$providedType = null;
		$possiblyProvided = null;
		$argumentReason = null;
		if (array_key_exists($name, $vars)) {
			$providedType = $vars[$name];
			if (isset($context->getMaybe()[$name]) && !array_key_exists($name, $namedKeys)) {
				$possiblyProvided = $context->getMaybe()[$name];
			}
		} elseif (isset($scopeMaybe[$name])) {
			$argumentReason = $scopeMaybe[$name][1];
		} elseif ($opener !== null) {
			$argumentReason = $opener;
		} else {
			if (in_array($name, $defaultNames, true)) {
				return [];
			}

			return [
				new Diagnostic(
					'orisai.nette.latte.includeMissingVariable',
					sprintf(
						"Include target '%s' requires variable \$%s (%s) that is not provided and has no default.",
						$targetPath,
						$name,
						$declaredType,
					),
					$site->getLatteLine(),
				),
			];
		}

		// Provided by the arguments on some of their values only, or by arguments whose names are not known.
		if ($argumentReason !== null && !in_array($name, $defaultNames, true)) {
			return [
				new Diagnostic(
					'orisai.nette.latte.includePossiblyMissingVariable',
					sprintf(
						"Include target '%s' requires variable \$%s (%s) that might not be provided.",
						$targetPath,
						$name,
						$declaredType,
					),
					$site->getLatteLine(),
					sprintf('This include %s, and it has no default.', $argumentReason),
				),
			];
		}

		// Provided where the includer has it, which it may not.
		if ($possiblyProvided !== null && !in_array($name, $defaultNames, true)) {
			return [
				new Diagnostic(
					'orisai.nette.latte.includePossiblyMissingVariable',
					sprintf(
						"Include target '%s' requires variable \$%s (%s) that might not be provided.",
						$targetPath,
						$name,
						$declaredType,
					),
					$site->getLatteLine(),
					sprintf(
						'This include passes it only when it is defined - %s, and it has no default.',
						$possiblyProvided,
					),
				),
			];
		}

		if ($providedType === null) {
			return [];
		}

		return $this->checkMismatch($site, $name, $declaredType, $providedType, $targetPath);
	}

	/**
	 * @return list<Diagnostic>
	 */
	private function checkMismatch(
		IncludeTarget $site,
		string $name,
		string $declaredType,
		string $providedType,
		string $targetPath
	): array
	{
		try {
			$declared = $this->typeStringResolver->resolve($declaredType);
		} catch (Throwable $e) {
			return [];
		}

		try {
			$provided = $this->typeStringResolver->resolve($providedType);
		} catch (Throwable $e) { // @codeCoverageIgnoreStart a provided type is a description or a declaration that parsed
			return [];
		} // @codeCoverageIgnoreEnd

		// Only a definite no is reported, a maybe stays silent.
		if (!$declared->isSuperTypeOf($provided)->no()) {
			return [];
		}

		return [
			new Diagnostic(
				self::MISMATCH,
				sprintf(
					"Variable \$%s provided as %s does not match declared type %s in '%s'.",
					$name,
					$provided->describe(VerbosityLevel::getRecommendedLevelByType($declared, $provided)),
					$declaredType,
					$targetPath,
				),
				$site->getLatteLine(),
			),
		];
	}

	/**
	 * @return list<string> the names of the top-level `{default}`s, as a nested one does not guarantee the variable, and
	 *   of the `{parameters}` with a default
	 */
	private function defaultNamesFor(string $absoluteFile): array
	{
		$names = $this->index->factsFor($absoluteFile)->getTopLevelDefaults();
		foreach ($this->index->declarationsFor($absoluteFile)->getParameters() ?? [] as [, $name, $default]) {
			if ($default !== null) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * @return array<string, string>
	 */
	private function includerTopLevelVars(string $projectRelativePath): array
	{
		$absolute = $this->absoluteFor($projectRelativePath);
		if ($absolute === null) {
			return []; // @codeCoverageIgnore only an analysed template has include sites
		}

		return $this->index->factsFor($absolute)->getTopLevelVars();
	}

	private function absoluteFor(string $projectRelativePath): ?string
	{
		if ($this->relativeToAbsolute === null) {
			$map = [];
			foreach ($this->universe->files() as $absolute) {
				$map[$this->universe->relativePath($absolute)] = $absolute;
			}

			$this->relativeToAbsolute = $map;
		}

		return $this->relativeToAbsolute[$projectRelativePath] ?? $this->universe->outsideFile($projectRelativePath);
	}

}
