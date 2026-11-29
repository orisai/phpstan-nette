<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
use OriPhpstan\Nette\Component\Tree\CollectedChildAdds;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\Latte\Includes\LatteUniverse;
use OriPhpstan\Nette\Latte\Rule\LatteAnalyzedFileMarkerCollector;
use OriPhpstan\Trace\Support\RerunValueExtension;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use function array_key_first;
use function array_keys;
use function count;
use function implode;
use function ksort;
use function sort;
use function sprintf;
use function strrpos;
use function substr;
use const SORT_STRING;

// The bridge's diagnostics, reported from the merged collected data rather than from each
// template's own parse - LatteTemplateGraphRule's placement and for its reason: PHPStan runs
// CollectedDataNode rules in AnalyserResultFinalizer after the result cache is restored AND saved,
// so the join against the discovery store and the Forms index re-runs in full on every analysis
// while the per-template macro collection stays content-addressed. A rename in a form builder
// therefore reaches its template on a WARM run, with no whole-cache salt and no new invalidation
// edge.
//
// Every verdict here is one-sided by construction. A name is reported only when EVERY linked renderer
// answers ABSENT; a single PRESENT is the legitimate shared-partial pattern, a single UNRESOLVED means
// some renderer's name set is not enumerable, and a renderer whose component did not resolve at all
// leaves the same gap one level up - none of which can be turned into "the name does not exist"
// without inventing the evidence. Silence is the default and every unproven situation falls into it.
//
// Two questions, asked in that order over the same resolved forms: does the named component EXIST
// (the unknown* identifiers), and - once it does - is the macro naming it one that component can
// ANSWER (the mismatch identifiers, whose vendor grounding lives in MacroSuitability). The second
// runs on a weaker gate than the first, for the reason ResolvedForm::identify() spells out.
//
// Deliberately no fixNode(): the check under-detects by construction, so an automated edit would
// delete markup that is correct.

/**
 * @implements Rule<CollectedDataNode>
 */
final class LatteFormsRule implements Rule
{

	public const UNKNOWN_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.unknownControl';

	public const UNKNOWN_FORM_IDENTIFIER = 'orisai.nette.latteForms.unknownForm';

	public const CONTAINER_AS_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.containerAsControl';

	public const CONTROL_AS_CONTAINER_IDENTIFIER = 'orisai.nette.latteForms.controlAsContainer';

	public const LABELLESS_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.labellessControl';

	private const MISMATCH_IDENTIFIERS = [
		MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL => self::CONTAINER_AS_CONTROL_IDENTIFIER,
		MacroSuitability::MISMATCH_CONTROL_AS_CONTAINER => self::CONTROL_AS_CONTAINER_IDENTIFIER,
		MacroSuitability::MISMATCH_NO_LABEL => self::LABELLESS_CONTROL_IDENTIFIER,
	];

	private FormMacroCollector $collector;

	private FormPairing $pairing;

	private MacroSuitability $suitability;

	private LatteUniverse $universe;

	private bool $enabled;

	private CollectedChildAdds $adds;

	public function __construct(
		ConfigurationGuard $guard,
		FormMacroCollector $collector,
		FormPairing $pairing,
		MacroSuitability $suitability,
		LatteUniverse $universe,
		CollectedChildAdds $adds
	)
	{
		$guard->validate();
		$this->collector = $collector;
		$this->pairing = $pairing;
		$this->suitability = $suitability;
		$this->universe = $universe;
		$this->adds = $adds;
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
		// Before any other work: a disabled bridge pays no store read, no template scan and no shape
		// resolution. It needs Forms, Latte and the discovery store for its template->renderer links.
		if (!$this->enabled) {
			return [];
		}

		$scope->trackValueDependency(RerunValueExtension::class, self::class);

		$adds = null;
		$outside = function (ResolvedForm $form, string $name) use (&$adds, $node): bool {
			$adds ??= $this->adds->of($node);
			$class = $form->getShape()->getClassName();

			return $class === null || $adds->reasons(
				$form->getRendererClass(),
				$form->getFormName() . '-' . $name,
				[$class],
			) !== [];
		};

		$rowKeys = self::rowKeyLines($node);

		$errors = [];
		foreach ($this->analysedTemplates($node) as $relPath) {
			$file = $this->universe->projectRoot() . '/' . $relPath;

			foreach ($this->collector->sitesFor($relPath) as $site) {
				$formName = $site->getFormName();
				if ($formName === null) {
					continue;
				}

				$notForm = $this->pairing->renderersProvingNoForm($relPath, $formName);
				if ($notForm !== []) {
					// "Is not a form", never "does not exist": a null shape means the analyser could not
					// answer, so the only claim this identifier can prove is about a component it DID
					// resolve, on every linked renderer, to something no form can be.
					$errors[] = RuleErrorBuilder::message(sprintf(
						"Component '%s' is not a form (%s).",
						$formName,
						self::renderers($notForm),
					))
						->identifier(self::UNKNOWN_FORM_IDENTIFIER)
						->file($file)
						->line($site->getLine())
						->build();
				}

				// A linked renderer the pairing could not resolve leaves the site's form set a SUBSET of
				// what may render this template, and a name absent from a subset is absent from nothing.
				// Same discipline as lookup()'s UNRESOLVED answer, one level up: there the analyser could
				// not enumerate a form's names, here it could not reach the form at all.
				$forms = $this->pairing->formsFor($relPath, $formName);
				if ($forms === [] || $this->pairing->hasUnresolvedRenderer($relPath, $formName)) {
					continue;
				}

				foreach ($site->getReferences() as $reference) {
					$name = $reference->getName();

					// An argument that is no name pattern names nothing, and an existence-checked reference is
					// the author's own declaration that presence is conditional (offsetExists throws
					// for nobody) - the same exemption the Forms extension's own does-not-exist rule
					// makes for isset() in PHP.
					if ($name === null || $reference->isGuarded()) {
						continue;
					}

					$containerPath = $reference->getContainerPath();
					$rowsProven = self::rowsProven($rowKeys[$relPath] ?? [], $reference);

					$absentFrom = $this->absentFrom($forms, $containerPath, $name, $outside, $rowsProven);
					if ($absentFrom !== []) {
						$errors[] = RuleErrorBuilder::message(sprintf(
							"Control '%s' does not exist on form '%s' (%s).",
							self::dottedPath($containerPath, $name),
							$formName,
							self::renderers($absentFrom),
						))
							->identifier(self::UNKNOWN_CONTROL_IDENTIFIER)
							->file($file)
							->line($reference->getLine())
							->build();

						continue;
					}

					// The name exists; the remaining question is whether the macro naming it is one
					// that component can answer. Absence and mismatch are mutually exclusive by
					// construction - a name reported absent resolves to no component on any form -
					// so the two never double-report the same line.
					$mismatch = $this->mismatchAcross($forms, $reference, $name, $rowsProven);
					if ($mismatch === null) {
						continue;
					}

					$errors[] = RuleErrorBuilder::message(self::mismatchMessage(
						$mismatch,
						self::dottedPath($containerPath, $name),
						$formName,
					))
						->identifier(self::MISMATCH_IDENTIFIERS[$mismatch['kind']])
						->file($file)
						->line($reference->getLine())
						->build();
				}
			}
		}

		return $errors;
	}

	// The multi-renderer join. Empty means silent, and the two ways of getting there are kept apart
	// on purpose: PRESENT anywhere is the shared-partial pattern (design §2's owner decision), while
	// UNRESOLVED anywhere is the certainty gate refusing to answer - a renderer whose name set the
	// analyser could not enumerate may well declare this very name.

	/**
	 * @param list<ResolvedForm> $forms
	 * @param list<string> $containerPath
	 * @param callable(ResolvedForm, string): bool $outside whether first-party code may add the name to the form
	 * @return list<string>
	 */
	private function absentFrom(
		array $forms,
		array $containerPath,
		string $name,
		callable $outside,
		bool $rowsProven
	): array
	{
		$renderers = [];
		foreach ($forms as $form) {
			$verdict = $form->lookup($containerPath, $name, $rowsProven);

			if ($verdict === ResolvedForm::LOOKUP_PRESENT) {
				return [];
			}

			if (
				$verdict === ResolvedForm::LOOKUP_UNRESOLVED
				&& ($containerPath !== [] || !$form->unresolvedOnlyOutside($name) || $outside($form, $name))
			) {
				return [];
			}

			$renderers[] = $form->getRendererClass();
		}

		return $renderers;
	}

	// The same multi-renderer join one question further in, and it declines for one more reason than
	// absence does: a mismatch must be the SAME mismatch on every linked renderer's form. A name that
	// is a container on one and a control on another is a shared partial whose two paths disagree,
	// which is the analysis being unable to tell a bug from a legitimate pattern - exactly what a
	// single PRESENT means for absence.

	/**
	 * @param list<ResolvedForm> $forms
	 * @return array{kind: MacroSuitability::MISMATCH_*, classes: list<string>, renderers: list<string>, similarOwnChild: string|null}|null
	 */
	private function mismatchAcross(array $forms, ControlReference $reference, string $name, bool $rowsProven): ?array
	{
		$kind = null;
		$classes = [];
		$renderers = [];
		$similar = [];

		foreach ($forms as $form) {
			$identity = $form->identify($reference->getContainerPath(), $name, $rowsProven);
			if ($identity === null) {
				return null;
			}

			$verdict = $this->suitability->mismatch($reference->getKind(), $identity);
			if ($verdict === null || ($kind !== null && $kind !== $verdict)) {
				return null;
			}

			$kind = $verdict;
			$similar[(string) $identity->getSimilarOwnChild()] = true;
			foreach ($identity->getClasses() ?? [] as $class) {
				$classes[$class] = true;
			}

			$renderers[] = $form->getRendererClass();
		}

		if ($kind === null) {
			return null;
		}

		// A decimal name is an int key.
		// @phpstan-ignore cast.useless
		$similarOwnChild = count($similar) === 1 ? (string) array_key_first($similar) : '';

		return [
			'kind' => $kind,
			'classes' => array_keys($classes),
			'renderers' => $renderers,
			'similarOwnChild' => $similarOwnChild === '' ? null : $similarOwnChild,
		];
	}

	/**
	 * @param array{kind: MacroSuitability::MISMATCH_*, classes: list<string>, renderers: list<string>, similarOwnChild: string|null} $mismatch
	 */
	private static function mismatchMessage(array $mismatch, string $path, string $formName): string
	{
		$renderers = self::renderers($mismatch['renderers']);

		if (
			$mismatch['kind'] === MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL
			&& $mismatch['similarOwnChild'] !== null
		) {
			$dot = strrpos($path, '.');

			return sprintf(
				"Component '%s' on form '%s' is a row of the replicator '%s', not a control;"
					. " the replicator's own child '%s' has a similar name (%s).",
				$path,
				$formName,
				$dot === false ? $path : substr($path, 0, $dot),
				$mismatch['similarOwnChild'],
				$renderers,
			);
		}

		if ($mismatch['kind'] === MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL) {
			return sprintf(
				"Component '%s' on form '%s' is a container, not a control (%s).",
				$path,
				$formName,
				$renderers,
			);
		}

		if ($mismatch['kind'] === MacroSuitability::MISMATCH_CONTROL_AS_CONTAINER) {
			return sprintf(
				"Component '%s' on form '%s' is a control, not a container (%s).",
				$path,
				$formName,
				$renderers,
			);
		}

		return sprintf(
			"Control '%s' on form '%s' is a %s, which renders no label (%s).",
			$path,
			$formName,
			self::renderers($mismatch['classes'], '|'),
			$renderers,
		);
	}

	// Per template, line and name pattern, whether every form macro value the compiled template holds there is
	// a row key (FormMacroNameCollector). One value that is not keeps every dynamic segment of the name unresolved.

	/**
	 * @return array<string, array<int, array<string, bool>>>
	 */
	private static function rowKeyLines(CollectedDataNode $node): array
	{
		$lines = [];
		foreach ($node->get(FormMacroNameCollector::class) as $perFile) {
			foreach ($perFile as [$relPath, $line, $pattern, $rowKey]) {
				$lines[$relPath][$line][$pattern] = ($lines[$relPath][$line][$pattern] ?? true) && $rowKey;
			}
		}

		return $lines;
	}

	/**
	 * @param array<int, array<string, bool>> $rowKeyLines
	 */
	private static function rowsProven(array $rowKeyLines, ControlReference $reference): bool
	{
		foreach ($reference->getDynamicNames() as [$line, $pattern]) {
			if (!($rowKeyLines[$line][$pattern] ?? false)) {
				return false;
			}
		}

		return true;
	}

	// The reportable set is the ANALYSED template set, never the whole .latte universe and never the
	// store's link set: a template nobody asked PHPStan to analyse gains no finding. Sorted here
	// because collected data arrives in whatever order the workers finished in.

	/**
	 * @return list<string>
	 */
	private function analysedTemplates(CollectedDataNode $node): array
	{
		$templates = [];
		foreach ($node->get(LatteAnalyzedFileMarkerCollector::class) as $perFile) {
			foreach ($perFile as $relPath) {
				$templates[$relPath] = true;
			}
		}

		ksort($templates, SORT_STRING);

		return array_keys($templates);
	}

	// The two sources of nesting compose into the one path Nette resolves at runtime: the lexical
	// {formContainer} chain, then the '-' segments Container::getComponent() explodes itself.

	/**
	 * @param list<string> $containerPath
	 */
	private static function dottedPath(array $containerPath, string $name): string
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
