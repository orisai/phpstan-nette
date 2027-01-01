<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Tree\ExistenceVerdict;
use OriPhpstan\Nette\Component\Tree\OffsetGetOverride;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Shape\VariantTip;
use OriPhpstan\Nette\Latte\Contradictions\ContradictedDeclarations;
use OriPhpstan\Nette\Latte\Forms\ComponentNameSyntax;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Forms\FormSite;
use OriPhpstan\Nette\Latte\Forms\MissingFormCollector;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Includes\ReachingRenderers;
use OriPhpstan\Nette\Latte\Includes\TemplateEdgeIndex;
use OriPhpstan\Nette\Latte\Rule\LatteAnalyzedFileMarkerCollector;
use OriPhpstan\Trace\Support\RerunValueExtension;
use OriPhpstan\Trace\Support\SentText;
use PhpParser\Node;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_column;
use function array_diff;
use function array_fill_keys;
use function array_intersect;
use function array_keys;
use function array_merge;
use function array_slice;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function ksort;
use function sort;
use function sprintf;
use function strrpos;
use function substr;
use function ucfirst;
use const SORT_STRING;

/**
 * Reports, from the merged collected data, whether the components a template's form macros name exist on the linked
 * renderers' forms and fit the macro.
 *
 * @phpstan-import-type Mismatch from MacroVerdict
 * @phpstan-import-type Evidence from MacroVerdict
 * @phpstan-import-type Outcome from ReferenceJudge
 * @phpstan-import-type Other from ReferenceJudge
 *
 * @implements Rule<CollectedDataNode>
 */
final class LatteFormsRule implements Rule
{

	public const UNKNOWN_CONTROL_IDENTIFIER = 'orisai.nette.component.noSuchComponent';

	public const UNKNOWN_FORM_IDENTIFIER = 'orisai.nette.latteForms.unknownForm';

	public const POSSIBLY_UNKNOWN_FORM_IDENTIFIER = 'orisai.nette.latteForms.possiblyUnknownForm';

	public const CONTAINER_AS_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.containerAsControl';

	public const CONTROL_AS_CONTAINER_IDENTIFIER = 'orisai.nette.latteForms.controlAsContainer';

	public const LABELLESS_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.labellessControl';

	public const POSSIBLY_UNKNOWN_CONTROL_IDENTIFIER = 'orisai.nette.component.possiblyNoSuchComponent';

	public const POSSIBLY_CONTAINER_AS_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.possiblyContainerAsControl';

	public const POSSIBLY_CONTROL_AS_CONTAINER_IDENTIFIER = 'orisai.nette.latteForms.possiblyControlAsContainer';

	public const POSSIBLY_LABELLESS_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.possiblyLabellessControl';

	public const OPAQUE_IDENTIFIER = 'orisai.nette.latteForms.formOpaque';

	private const MISMATCH_IDENTIFIERS = [
		MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL => self::CONTAINER_AS_CONTROL_IDENTIFIER,
		MacroSuitability::MISMATCH_CONTROL_AS_CONTAINER => self::CONTROL_AS_CONTAINER_IDENTIFIER,
		MacroSuitability::MISMATCH_NO_LABEL => self::LABELLESS_CONTROL_IDENTIFIER,
	];

	private const POSSIBLY_MISMATCH_IDENTIFIERS = [
		MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL => self::POSSIBLY_CONTAINER_AS_CONTROL_IDENTIFIER,
		MacroSuitability::MISMATCH_CONTROL_AS_CONTAINER => self::POSSIBLY_CONTROL_AS_CONTAINER_IDENTIFIER,
		MacroSuitability::MISMATCH_NO_LABEL => self::POSSIBLY_LABELLESS_CONTROL_IDENTIFIER,
	];

	private const MISMATCH_TIPS = [
		MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL => 'It is a container on %s.',
		MacroSuitability::MISMATCH_CONTROL_AS_CONTAINER => 'It is a control on %s.',
		MacroSuitability::MISMATCH_NO_LABEL => 'It renders no label on %s.',
	];

	private const MAX_RENDERERS = 3;

	private const OPAQUE_TIPS = [
		OpenedForms::NO_RENDERER => 'No class is known to render %s.',
		OpenedForms::NO_FORM => '%s is rendered with no form open.',
		OpenedForms::DYNAMIC_NAME => 'The form or a container open in %s is not named by a constant.',
		OpenedForms::NO_CALL => 'No tag is known to render the block, or the template, in %s.',
		OpenedForms::OF_LIBRARY => 'A template of a component library renders %s.',
	];

	private OpenForms $openForms;

	private FormPairing $pairing;

	private ReferenceJudge $judge;

	private LookAlikeConditions $lookAlikes;

	private FormScopeReads $scopeReads;

	private ?ReachingRenderers $reaching;

	private MacroSuitability $suitability;

	private LatteUniverse $universe;

	private bool $enabled;

	private ?ContradictedDeclarations $contradicted;

	public function __construct(
		ConfigurationGuard $guard,
		OpenForms $openForms,
		FormPairing $pairing,
		MacroSuitability $suitability,
		LatteUniverse $universe,
		LookAlikeConditions $lookAlikes,
		FormScopeReads $scopeReads,
		?ReachingRenderers $reaching = null,
		?ContradictedDeclarations $contradicted = null
	)
	{
		$guard->validate();
		$this->contradicted = $contradicted;
		$this->openForms = $openForms;
		$this->lookAlikes = $lookAlikes;
		$this->scopeReads = $scopeReads;
		$this->reaching = $reaching;
		$this->pairing = $pairing;
		$this->suitability = $suitability;
		$this->judge = new ReferenceJudge($pairing, new MacroVerdict($suitability));
		$this->universe = $universe;
		$this->enabled = $guard->isBridgeEnabled() && $guard->isLatteDiscoveryEnabled();
	}

	public function getNodeType(): string
	{
		return CollectedDataNode::class;
	}

	/**
	 * @param CollectedDataNode $node
	 * @return list<IdentifierRuleError>
	 */
	public function processNode(Node $node, Scope $scope): array
	{
		if (!$this->enabled) {
			return [];
		}

		$scope->trackValueDependency(RerunValueExtension::class, self::class);

		$rowKeys = self::rowKeyLines($node);
		$checked = self::checkedForms($node);
		$adds = self::templateAdds($node);
		$tags = TagChecks::collected($node);
		$this->judge = $this->judge->withValues(self::values($node));
		$missing = [];
		foreach (SentText::decode($node->get(MissingFormCollector::class)) as $perFile) {
			foreach ($perFile as [$template, $line, $name, $renderers]) {
				$missing[$template][$line][$name] = [...($missing[$template][$line][$name] ?? []), ...$renderers];
			}
		}

		$errors = [];
		foreach ($this->analysedTemplates($node) as $relPath) {
			$file = $this->universe->projectRoot() . '/' . $relPath;

			$openings = $this->openForms->openingsOf($relPath);
			$checks = TagChecks::of(
				$tags[$relPath] ?? [],
				array_column($openings, 'references'),
			);
			foreach ($openings as $opening) {
				$site = $opening['site'];
				$opened = $opening['opened'];
				if ($site !== null && !($checked[$relPath][$site->getLine()][(string) $site->getFormName()] ?? false)) {
					foreach ($opened->getForms() as $form) {
						if (
							$form->getTemplate() !== $relPath
							|| $form->getContainerPath() !== []
							|| $form->getValueLine() !== null
						) {
							continue;
						}

						$possible = $form->isOfPossibleRenderers();
						$notForm = $this->pairing->renderersWithoutForm($relPath, $form->getFormName(), $possible);
						if ($notForm === []) {
							continue;
						}

						$errors[] = $this->notFormError(
							$form->getFormName(),
							$notForm,
							$this->pairing->formsFor($relPath, $form->getFormName(), $possible),
							$this->pairing->unresolvedRenderers($relPath, $form->getFormName(), $possible),
							$possible,
							$file,
							$site->getLine(),
						);
					}
				}

				$containers = [];
				foreach ($opening['references'] as $reference) {
					if ($this->judge->isInDynamicContainer($relPath, $opened, $reference, $rowKeys)) {
						$containers[$reference->getDynamicNames()[0][0] ?? $reference->getLine()] = true;
					}

					$outsideRead = $this->scopeReads->error(
						$reference,
						$this->judge->groups($relPath, $opened, $reference, $rowKeys),
						$file,
						$scope,
					);
					if ($outsideRead !== null) {
						$errors[] = $outsideRead;
					}

					$outcomes = $this->judge->judge(
						$relPath,
						$opened,
						$reference,
						$rowKeys,
						$checks->proofsOf($reference),
						$checks->passedOf($reference),
					);
					foreach ($outcomes as $outcome) {
						$added = self::isAddedByTemplate($outcome, $relPath, $opened, $adds);
						$error = self::outcomeError(
							$outcome,
							$added,
							$file,
							$this->partlyTip($relPath, $reference, $outcome, $checks),
						);
						if ($error !== null) {
							$errors[] = $error;
						}
					}
				}

				foreach (array_keys($containers) as $line) {
					$errors[] = RuleErrorBuilder::message(
						'The form container is not named by a constant: the names in it are not checked.',
					)
						->identifier(self::OPAQUE_IDENTIFIER)
						->tip('Name the container by a constant, or a row of a replicator by its key, to check them.')
						->file($file)
						->line($line)
						->build();
				}

				$opaque = $this->opaque(
					$site,
					$opened,
					$opening['references'],
					$site === null ? [] : ($missing[$relPath][$site->getLine()][(string) $site->getFormName()] ?? []),
					$scope,
				);
				if ($opaque !== null) {
					$errors[] = RuleErrorBuilder::message($opaque[1])
						->identifier(self::OPAQUE_IDENTIFIER)
						->tip($opaque[2])
						->file($file)
						->line($opaque[0])
						->build();
				}
			}
		}

		return $errors;
	}

	/**
	 * What of the form's tags is not checked, and why.
	 *
	 * @param list<ControlReference> $references
	 * @param list<string> $missing the renderers the `{form}` is reported on as they may not hold the component
	 * @return array{int, string, string}|null line, message and tip; null where a form is known for each of them or none is named by a constant
	 */
	private function opaque(
		?FormSite $site,
		OpenedForms $opened,
		array $references,
		array $missing,
		DependencyTracker $scope
	): ?array
	{
		$line = null;
		foreach ($references as $reference) {
			$name = $reference->getName();
			if ($name !== null && !$reference->isGuarded() && !ComponentNameSyntax::hasDynamicSegment($name)) {
				$line ??= $reference->getLine();
			}
		}

		if ($line === null) {
			return null;
		}

		$why = [];
		$known = false;
		$unnamed = [];
		$valued = [];
		$roots = [];
		foreach ($opened->getForms() as $form) {
			$opening = $form->getTemplate();
			$name = $form->getFormName();
			[, $forms, $unresolved] = $this->judge->resolve($form);
			$unresolved = array_diff($unresolved, $missing);
			if ($forms !== []) {
				$known = true;
			} elseif ($form->getValueLine() !== null) {
				// The contradicted declaration is reported.
				if (
					$this->contradicted === null
					|| !$this->contradicted->contradictsForm($this->universe->absolutePath($opening))
				) {
					$valued[$opening] = true;
				}
			} elseif ($unresolved !== []) {
				$unnamed[$name] = array_merge($unnamed[$name] ?? [], $unresolved);
			}

			if ($this->reaching !== null && $form->getValueLine() === null) {
				foreach ($this->reaching->rootsWithoutRenderer($opening, $scope) as $root) {
					$roots[$root] = true;
				}
			}
		}

		foreach ($unnamed as $name => $renderers) {
			$why[] = sprintf(
				"What the component '%s' of %s is, is not known.",
				$name,
				self::listed(array_values(array_unique($renderers))),
			);
		}

		$unknowns = $opened->getUnknown();
		$dynamic = array_keys($valued + array_fill_keys($unknowns[OpenedForms::DYNAMIC_NAME] ?? [], true));
		if ($dynamic !== []) {
			sort($dynamic, SORT_STRING);
			$unknowns[OpenedForms::DYNAMIC_NAME] = $dynamic;
			ksort($unknowns);
		}

		foreach ($unknowns as $reason => $templates) {
			foreach ($templates as $unknown) {
				if ($reason !== OpenedForms::NO_RENDERER) {
					$why[] = $site !== null && $reason === OpenedForms::DYNAMIC_NAME
						? 'Name the form by a constant to check them.'
						: sprintf(self::OPAQUE_TIPS[$reason], $unknown);
				} elseif ($this->reaching === null || $this->reaching->mayHaveUnknownRenderer($unknown, $scope)) {
					$roots[$unknown] = true;
				}
			}
		}

		ksort($roots, SORT_STRING);
		foreach (array_keys($roots) as $root) {
			$why[] = sprintf(self::OPAQUE_TIPS[OpenedForms::NO_RENDERER], $root);
		}

		if ($why === []) {
			return null;
		}

		$formName = $site === null ? null : $site->getFormName();
		if ($site !== null) {
			$line = $site->getLine();
		}

		$more = count($why) - self::MAX_RENDERERS;
		$tip = implode(' ', array_slice($why, 0, self::MAX_RENDERERS))
			. ($more > 0 ? sprintf(' And %d more.', $more) : '');

		if ($known) {
			return [
				$line,
				$formName === null
					? 'These tags outside a {form} may be rendered in a form that is not known as well: their names are not checked against it.'
					: sprintf(
						"Form '%s' may be of a renderer that is not known as well: the names in it are not checked against that one.",
						$formName,
					),
				$tip,
			];
		}

		if ($formName !== null) {
			return [$line, sprintf("Form '%s' is not known: the names in it are not checked.", $formName), $tip];
		}

		return [
			$line,
			$site === null
				? 'The form these tags outside a {form} are rendered in is not known: their names are not checked.'
				: 'The form is not named by a constant: the names in it are not checked.',
			$tip,
		];
	}

	/**
	 * @param Outcome $outcome
	 * @param string|null $partlyTip as of partlyTip()
	 * @return IdentifierRuleError|null null for a judgement at the end of the run
	 */
	private static function outcomeError(
		array $outcome,
		bool $added,
		string $file,
		?string $partlyTip
	): ?IdentifierRuleError
	{
		$reference = $outcome['reference'];
		$formName = $outcome['formName'];
		$line = $reference->getLine();
		$path = self::dottedPath($reference->getContainerPath(), (string) $reference->getName());
		$override = $outcome['override'];
		if ($override !== null && !$override[3]) {
			return ExistenceVerdict::overridden(
				(string) $reference->getName(),
				$override[0],
				[$override[1], $override[2]],
				$file,
				$line,
			);
		}

		$mismatch = $outcome['mismatch'];
		$subclassReason = $override === null ? null : OffsetGetOverride::subclassReason($override[1]);
		if ($outcome['evidence'] !== null) {
			return self::possiblyError(
				$mismatch === null
					? [MacroVerdict::POSSIBLY_ABSENT, $outcome['evidence']]
					: [MacroVerdict::POSSIBLY_MISMATCH, $outcome['evidence'], $mismatch],
				$path,
				$formName,
				$file,
				$line,
				$subclassReason,
				$partlyTip,
			);
		}

		$tip = self::othersTip($outcome['others'], $outcome['chosenAtRuntime'], $outcome['possible']);
		if ($added) {
			$tip = ($tip === null ? '' : $tip . ' ') . 'A template adds a component of the name, or of one that is no constant.';
		}

		if ($subclassReason !== null) {
			$tip = ($mismatch === null
				? self::missingTip($outcome['renderers'])
				: sprintf(self::MISMATCH_TIPS[$mismatch['kind']], self::formsOf($mismatch['renderers'])))
				. ($tip === null ? '' : ' ' . $tip)
				. ' ' . self::subclassTip($subclassReason);
		}

		if ($mismatch !== null) {
			$error = RuleErrorBuilder::message(self::mismatchMessage(
				$mismatch,
				$path,
				$formName,
				$tip === null ? null : $mismatch['renderers'],
			))
				->identifier($tip === null
					? self::MISMATCH_IDENTIFIERS[$mismatch['kind']]
					: self::POSSIBLY_MISMATCH_IDENTIFIERS[$mismatch['kind']])
				->file($file)
				->line($line);

			return $tip === null ? $error->build() : $error->tip($tip)->build();
		}

		if ($tip !== null) {
			// Another form or an override may be read here, which the reads before the tag have passed as well.
			return $reference->isPassed()
				? null
				: self::possiblyUnknownControl($path, $formName, $outcome['renderers'], $tip, $file, $line);
		}

		return $outcome['kind'] === ReferenceJudge::PENDING
			? null
			: self::unknownControl($path, $formName, $outcome['renderers'], $file, $line);
	}

	/**
	 * Which containers have a component some forms hold on some paths only, and the check that proves it.
	 *
	 * @param Outcome $outcome
	 */
	private function partlyTip(
		string $template,
		ControlReference $reference,
		array $outcome,
		TagChecks $checks
	): ?string
	{
		$check = self::checkOf($reference, $outcome);
		$conditions = $checks->conditionsOf($reference);
		$variants = [];
		$lookAlike = null;
		$isRow = false;
		foreach ($outcome['partly'] as [$origin, $name, $container, $row]) {
			if ($row) {
				$isRow = true;

				continue;
			}

			$variant = $container === null ? null : VariantTip::of($origin, $container, $name);
			if ($variant !== null) {
				$variants[$variant] = $variant;
			}

			$lookAlike ??= $this->lookAlikes->tip($template, $conditions, $origin, $name, 'this tag', $check);
		}

		if ($isRow) {
			$variants[] = 'The replicator holds the rows added to it, and a tag creates none. Iterate the rows.';
		}

		$last = $lookAlike ?? ($check === null ? null : sprintf('Check it with %s first.', $check));
		$sentences = [...array_values($variants), ...($last === null ? [] : [$last])];

		return $sentences === [] ? null : implode(' ', $sentences);
	}

	/**
	 * The existence check that proves the component of the reference, in the syntax of its tag.
	 *
	 * @param Outcome $outcome
	 */
	private static function checkOf(ControlReference $reference, array $outcome): ?string
	{
		$name = (string) $reference->getName();
		$around = $reference->getContainerPath();
		if (ComponentNameSyntax::hasDynamicSegment($name)) {
			return null;
		}

		if ($reference->isOfFormVariable() && !in_array(ComponentNameSyntax::DYNAMIC_SEGMENT, $around, true)) {
			$read = '$form' . self::offsets([...$around, $name]);
		} elseif ($around !== []) {
			$read = '$formContainer' . self::offsets([$name]);
		} elseif (
			$outcome['byName']
			&& !in_array(ComponentNameSyntax::DYNAMIC_SEGMENT, $outcome['reference']->getContainerPath(), true)
		) {
			$read = '$control' . self::offsets([
				$outcome['formName'],
				...$outcome['reference']->getContainerPath(),
				$name,
			]);
		} else {
			return null;
		}

		return $reference->getKind() === ControlReference::KIND_NAME_ATTR
			? sprintf('n:ifset="%s"', $read)
			: sprintf('{ifset %s}', $read);
	}

	/**
	 * @param non-empty-list<string> $names
	 */
	private static function offsets(array $names): string
	{
		return "['" . implode("']['", $names) . "']";
	}

	/**
	 * Why a finding on one form is possible only: the other forms open at the place.
	 *
	 * @param list<Other> $others
	 */
	private static function othersTip(array $others, bool $chosenAtRuntime, bool $possible): ?string
	{
		$why = [];
		foreach ($others as $other) {
			$why[] = sprintf(
				$other['present'] ? "It exists on form '%s' (%s)." : "Form '%s' (%s) may be open here as well.",
				$other['formName'],
				self::listed($other['renderers']),
			);
		}

		if ($chosenAtRuntime) {
			$why[] = 'The block is rendered by a tag whose target is not a constant.';
		}

		if ($possible) {
			$why[] = TemplateEdgeIndex::POSSIBLE_TIP;
		}

		return $why === [] ? null : implode(' ', $why);
	}

	/**
	 * @param list<string> $renderers
	 * @return array{string, string, bool}|null the first renderer overriding offsetGet(), the override and whether only a
	 *   renderer extending another one of the template has it
	 */
	private function overrideOf(array $renderers): ?array
	{
		$override = $this->suitability->overrideOfAny($renderers);
		if ($override === null) {
			return null;
		}

		foreach ($renderers as $renderer) {
			if ($this->suitability->overrideOf($renderer) === $override[0]) {
				return [$renderer, ...$override];
			}
		}

		return null; // @codeCoverageIgnore overrideOfAny() answers the override of one of the renderers
	}

	/**
	 * The finding of a {form} naming a component that is no form on some renderers, certain where it is one on no other.
	 *
	 * @param non-empty-list<string> $notForm
	 * @param list<ResolvedForm> $forms
	 * @param list<string> $unresolved
	 */
	private function notFormError(
		string $formName,
		array $notForm,
		array $forms,
		array $unresolved,
		bool $possible,
		string $file,
		int $line
	): IdentifierRuleError
	{
		$override = $this->overrideOf($notForm);
		if ($override !== null && !$override[2]) {
			return ExistenceVerdict::overridden($formName, $override[0], [$override[1], false], $file, $line);
		}

		$why = [];
		$renderers = [...$notForm, ...$unresolved];
		if ($forms !== []) {
			$with = [];
			foreach ($forms as $form) {
				$with[] = $form->getRendererClass();
			}

			$renderers = [...$renderers, ...$with];
			$why[] = sprintf('It is a form on %s.', self::listed($with));
		}

		if ($unresolved !== []) {
			$why[] = sprintf('What it is on %s is not known.', self::listed($unresolved));
		}

		if ($override !== null) {
			$why[] = sprintf('The component may be another one: %s.', OffsetGetOverride::subclassReason($override[1]));
		}

		if ($possible) {
			$why[] = TemplateEdgeIndex::POSSIBLE_TIP;
		}

		// Never "does not exist": the claim is about a component the renderers resolved.
		$error = RuleErrorBuilder::message(sprintf(
			$why === [] ? "Component '%s' is not a form (%s)." : "Component '%s' may not be a form (%s).",
			$formName,
			self::renderers($renderers),
		))
			->identifier($why === [] ? self::UNKNOWN_FORM_IDENTIFIER : self::POSSIBLY_UNKNOWN_FORM_IDENTIFIER)
			->file($file)
			->line($line);
		if ($why !== []) {
			$error->tip(sprintf('It is not a form on %s. ', self::listed($notForm)) . implode(' ', $why));
		}

		return $error->build();
	}

	/**
	 * @param list<string> $renderers
	 */
	public static function unknownControl(
		string $path,
		string $formName,
		array $renderers,
		string $file,
		int $line
	): IdentifierRuleError
	{
		return RuleErrorBuilder::message(sprintf(
			"Control '%s' does not exist on form '%s' (%s).",
			$path,
			$formName,
			self::renderers($renderers),
		))
			->identifier(self::UNKNOWN_CONTROL_IDENTIFIER)
			->file($file)
			->line($line)
			->build();
	}

	/**
	 * @param list<string> $renderers
	 */
	public static function possiblyUnknownControl(
		string $path,
		string $formName,
		array $renderers,
		string $tip,
		string $file,
		int $line
	): IdentifierRuleError
	{
		return RuleErrorBuilder::message(sprintf(
			"Control '%s' may not exist on form '%s' (%s).",
			$path,
			$formName,
			self::renderers($renderers),
		))
			->identifier(self::POSSIBLY_UNKNOWN_CONTROL_IDENTIFIER)
			->tip($tip)
			->file($file)
			->line($line)
			->build();
	}

	/**
	 * The tip's sentence of the forms lacking a control.
	 *
	 * @param list<string> $renderers
	 */
	public static function missingTip(array $renderers): string
	{
		return sprintf('It is missing on %s.', self::formsOf($renderers));
	}

	/** The tip's sentence of a form only a subclass may replace. */
	public static function subclassTip(string $subclassReason): string
	{
		return sprintf('The form may be another one: %s.', $subclassReason);
	}

	/**
	 * @param array{MacroVerdict::POSSIBLY_ABSENT, Evidence}|array{MacroVerdict::POSSIBLY_MISMATCH, Evidence, Mismatch} $possibly
	 */
	private static function possiblyError(
		array $possibly,
		string $path,
		string $formName,
		string $file,
		int $line,
		?string $subclassReason,
		?string $partlyTip
	): IdentifierRuleError
	{
		$evidence = $possibly[1];
		$why = [];
		$partly = array_values(array_intersect($evidence['present'], $evidence['lacking']));
		$evidence['present'] = array_values(array_diff($evidence['present'], $partly));
		$evidence['lacking'] = array_values(array_diff($evidence['lacking'], $partly));
		$mismatch = $possibly[0] === MacroVerdict::POSSIBLY_MISMATCH ? $possibly[2] : null;
		if ($mismatch === null) {
			if ($evidence['present'] !== []) {
				$why[] = sprintf('It exists on %s.', self::formsOf($evidence['present']));
			}
		} else {
			$why[] = sprintf(self::MISMATCH_TIPS[$mismatch['kind']], self::formsOf($mismatch['renderers']));
			if ($evidence['present'] !== []) {
				$why[] = sprintf('It fits the macro on %s.', self::formsOf($evidence['present']));
			}

			if ($evidence['unfit'] !== []) {
				$why[] = sprintf('It does not fit the macro on %s either.', self::formsOf($evidence['unfit']));
			}

			if ($evidence['unknown'] !== []) {
				$why[] = sprintf('Its kind on %s is not known.', self::formsOf($evidence['unknown']));
			}
		}

		if ($partly !== []) {
			$why[] = sprintf(
				$mismatch === null ? 'It exists on %s on some paths only.' : 'It fits the macro on %s on some paths only.',
				self::formsOf($partly),
			);
		}

		if ($evidence['lacking'] !== []) {
			$why[] = self::missingTip($evidence['lacking']);
		}

		$opened = [];
		foreach ($evidence['open'] as $renderer => $reasons) {
			$opened[implode(', ', $reasons)][] = $renderer;
		}

		foreach ($opened as $reasons => $renderers) {
			$why[] = sprintf('%s opened by: %s.', ucfirst(self::formsOf($renderers)), $reasons);
		}

		if ($evidence['unresolved'] !== []) {
			$why[] = sprintf(
				'%s %s not resolved.',
				ucfirst(self::formsOf($evidence['unresolved'])),
				count($evidence['unresolved']) === 1 ? 'is' : 'are',
			);
		}

		if ($subclassReason !== null) {
			$why[] = self::subclassTip($subclassReason);
		}

		if ($mismatch === null) {
			if ($partly !== [] && $partlyTip !== null) {
				$why[] = $partlyTip;
			}

			return self::possiblyUnknownControl(
				$path,
				$formName,
				$evidence['renderers'],
				implode(' ', $why),
				$file,
				$line,
			);
		}

		return RuleErrorBuilder::message(self::mismatchMessage($mismatch, $path, $formName, $evidence['renderers']))
			->identifier(self::POSSIBLY_MISMATCH_IDENTIFIERS[$mismatch['kind']])
			->tip(implode(' ', $why))
			->file($file)
			->line($line)
			->build();
	}

	/**
	 * @param list<string> $renderers
	 */
	private static function formsOf(array $renderers): string
	{
		return (count($renderers) === 1 ? 'the form of ' : 'the forms of ') . self::listed($renderers);
	}

	/**
	 * @param list<string> $classes
	 */
	private static function listed(array $classes): string
	{
		sort($classes, SORT_STRING);
		$shown = array_slice($classes, 0, self::MAX_RENDERERS);
		$more = count($classes) - count($shown);

		return implode(', ', $shown) . ($more > 0 ? sprintf(' and %d other%s', $more, $more === 1 ? '' : 's') : '');
	}

	/**
	 * @param Mismatch $mismatch
	 * @param list<string>|null $possibly the renderers of a possible mismatch
	 */
	private static function mismatchMessage(
		array $mismatch,
		string $path,
		string $formName,
		?array $possibly = null
	): string
	{
		$renderers = self::renderers($possibly ?? $mismatch['renderers']);
		$is = $possibly === null ? 'is' : 'may be';

		if (
			$mismatch['kind'] === MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL
			&& $mismatch['similarOwnChild'] !== null
		) {
			$dot = strrpos($path, '.');

			return sprintf(
				"Component '%s' on form '%s' %s a row of the replicator '%s', not a control;"
					. " the replicator's own child '%s' has a similar name (%s).",
				$path,
				$formName,
				$is,
				$dot === false ? $path : substr($path, 0, $dot),
				$mismatch['similarOwnChild'],
				$renderers,
			);
		}

		if ($mismatch['kind'] === MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL) {
			return sprintf(
				"Component '%s' on form '%s' %s a container, not a control (%s).",
				$path,
				$formName,
				$is,
				$renderers,
			);
		}

		if ($mismatch['kind'] === MacroSuitability::MISMATCH_CONTROL_AS_CONTAINER) {
			return sprintf(
				"Component '%s' on form '%s' %s a control, not a container (%s).",
				$path,
				$formName,
				$is,
				$renderers,
			);
		}

		return sprintf(
			"Control '%s' on form '%s' %s a %s, which renders no label (%s).",
			$path,
			$formName,
			$is,
			self::renderers($mismatch['classes'], '|'),
			$renderers,
		);
	}

	/**
	 * @return array{array<string, true>, array<string, true>} the names templates add to a container, and the templates adding one of no constant name
	 */
	private static function templateAdds(CollectedDataNode $node): array
	{
		$names = [];
		$unknown = [];
		foreach (SentText::decode($node->get(TemplateAddCollector::class)) as $perFile) {
			foreach ($perFile as [$relPath, $segments]) {
				if ($segments === null) {
					$unknown[$relPath] = true;
				}

				foreach ($segments ?? [] as $segment) {
					$names[$segment] = true;
				}
			}
		}

		return [$names, $unknown];
	}

	/**
	 * Whether a template may have added the component a finding of this rule calls missing.
	 *
	 * @param Outcome $outcome
	 * @param array{array<string, true>, array<string, true>} $adds as of templateAdds()
	 */
	private static function isAddedByTemplate(
		array $outcome,
		string $relPath,
		OpenedForms $opened,
		array $adds
	): bool
	{
		if ($outcome['kind'] !== ReferenceJudge::ABSENT) {
			return false;
		}

		$path = [...$outcome['reference']->getContainerPath(), (string) $outcome['reference']->getName()];
		foreach (explode('-', implode('-', $path)) as $segment) {
			if (isset($adds[0][$segment])) {
				return true;
			}
		}

		foreach ($opened->getForms() as $form) {
			if (isset($adds[1][$form->getTemplate()])) {
				return true;
			}
		}

		return isset($adds[1][$relPath]);
	}

	/**
	 * @return array<string, array<int, array<string, bool>>> template => line => name => whether each `{form}` there is one the template checked to be a form
	 */
	private static function checkedForms(CollectedDataNode $node): array
	{
		$checked = [];
		foreach (SentText::decode($node->get(FormOpeningCollector::class)) as $perFile) {
			foreach ($perFile as [$relPath, $line, $name, $isChecked, $shapes]) {
				if ($shapes !== null) {
					continue;
				}

				$checked[$relPath][$line][$name] = ($checked[$relPath][$line][$name] ?? true) && $isChecked;
			}
		}

		return $checked;
	}

	/**
	 * The forms the values of `{form $form}` are, where every form the value may be has a shape.
	 *
	 * @return array<string, array<int, array{string, list<ResolvedForm>}>>
	 */
	private static function values(CollectedDataNode $node): array
	{
		$found = [];
		$names = [];
		$unknown = [];
		foreach (SentText::decode($node->get(FormOpeningCollector::class)) as $perFile) {
			foreach ($perFile as [$relPath, $line, $name, , $shapes]) {
				if ($shapes === []) {
					$unknown[$relPath][$line] = true;
				}

				foreach ($shapes ?? [] as $form) {
					$names[$relPath][$line] = $name;
					$found[$relPath][$line][implode("\0", $form)] = $form;
				}
			}
		}

		$values = [];
		foreach ($found as $relPath => $lines) {
			foreach ($lines as $line => $written) {
				if (isset($unknown[$relPath][$line])) {
					continue;
				}

				$forms = [];
				ksort($written, SORT_STRING);
				foreach ($written as [$owner, $expression, $shape]) {
					$forms[] = new ResolvedForm(
						$owner,
						$names[$relPath][$line],
						FormOpeningCollector::readShape($shape),
						$expression,
					);
				}

				$values[$relPath][$line] = [$names[$relPath][$line], $forms];
			}
		}

		return $values;
	}

	/**
	 * @return array<string, array<int, array<string, bool>>> template => line => name pattern => whether every form macro value there is a row key
	 */
	private static function rowKeyLines(CollectedDataNode $node): array
	{
		$lines = [];
		foreach (SentText::decode($node->get(FormMacroNameCollector::class)) as $perFile) {
			foreach ($perFile as [$relPath, $line, $pattern, $rowKey]) {
				$lines[$relPath][$line][$pattern] = ($lines[$relPath][$line][$pattern] ?? true) && $rowKey;
			}
		}

		return $lines;
	}

	/**
	 * The analysed templates, sorted: a template nobody asked to analyse gains no finding, and workers finish in any
	 * order.
	 *
	 * @return list<string>
	 */
	private function analysedTemplates(CollectedDataNode $node): array
	{
		$templates = [];
		foreach (SentText::decode($node->get(LatteAnalyzedFileMarkerCollector::class)) as $perFile) {
			foreach ($perFile as $relPath) {
				$templates[$relPath] = true;
			}
		}

		ksort($templates, SORT_STRING);

		return array_keys($templates);
	}

	/**
	 * The path Nette resolves at runtime: the lexical {formContainer} chain, then the '-' segments of the name.
	 *
	 * @param list<string> $containerPath
	 */
	public static function dottedPath(array $containerPath, string $name): string
	{
		return implode('.', [
			...$containerPath,
			...ComponentPath::split($name),
		]);
	}

	/**
	 * @param list<string> $classes
	 */
	private static function renderers(array $classes, string $glue = ', '): string
	{
		sort($classes, SORT_STRING);

		return implode($glue, $classes);
	}

}
