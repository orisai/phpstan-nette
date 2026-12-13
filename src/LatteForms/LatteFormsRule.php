<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\LatteForms;

use OriPhpstan\Nette\Component\Shape\ComponentPath;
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
use function array_keys;
use function array_slice;
use function assert;
use function count;
use function implode;
use function ksort;
use function sort;
use function sprintf;
use function strrpos;
use function substr;
use function ucfirst;
use const SORT_STRING;

// The bridge's diagnostics, reported from the merged collected data rather than from each
// template's own parse - LatteTemplateGraphRule's placement and for its reason: PHPStan runs
// CollectedDataNode rules in AnalyserResultFinalizer after the result cache is restored AND saved,
// so the join against the discovery store and the Forms index re-runs in full on every analysis
// while the per-template macro collection stays content-addressed. A rename in a form builder
// therefore reaches its template on a WARM run, with no whole-cache salt and no new invalidation
// edge.
//
// A certain verdict needs EVERY linked renderer to answer ABSENT; a single PRESENT is the shared-partial
// pattern, a single open form means some renderer's name set is not enumerable, and a renderer whose
// component did not resolve at all leaves the same gap one level up - none of which can be turned into
// "the name does not exist" without inventing the evidence. Those are the possibly verdicts, their tip
// naming the gap; a reference no renderer resolves a form for is silent.
//
// Two questions, asked in that order over the same resolved forms: does the named component EXIST
// (the unknown* identifiers), and - once it does - is the macro naming it one that component can
// ANSWER (the mismatch identifiers, whose vendor grounding lives in MacroSuitability). The second
// runs on a weaker gate than the first, for the reason ResolvedForm::identify() spells out.
//
// Deliberately no fixNode(): the check under-detects by construction, so an automated edit would
// delete markup that is correct.

/**
 * @phpstan-import-type Mismatch from MacroVerdict
 * @phpstan-import-type Evidence from MacroVerdict
 *
 * @implements Rule<CollectedDataNode>
 */
final class LatteFormsRule implements Rule
{

	public const UNKNOWN_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.unknownControl';

	public const UNKNOWN_FORM_IDENTIFIER = 'orisai.nette.latteForms.unknownForm';

	public const CONTAINER_AS_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.containerAsControl';

	public const CONTROL_AS_CONTAINER_IDENTIFIER = 'orisai.nette.latteForms.controlAsContainer';

	public const LABELLESS_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.labellessControl';

	public const POSSIBLY_UNKNOWN_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.possiblyUnknownControl';

	public const POSSIBLY_CONTAINER_AS_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.possiblyContainerAsControl';

	public const POSSIBLY_CONTROL_AS_CONTAINER_IDENTIFIER = 'orisai.nette.latteForms.possiblyControlAsContainer';

	public const POSSIBLY_LABELLESS_CONTROL_IDENTIFIER = 'orisai.nette.latteForms.possiblyLabellessControl';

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

	private FormMacroCollector $collector;

	private FormPairing $pairing;

	private MacroVerdict $verdict;

	private LatteUniverse $universe;

	private bool $enabled;

	public function __construct(
		ConfigurationGuard $guard,
		FormMacroCollector $collector,
		FormPairing $pairing,
		MacroSuitability $suitability,
		LatteUniverse $universe
	)
	{
		$guard->validate();
		$this->collector = $collector;
		$this->pairing = $pairing;
		$this->verdict = new MacroVerdict($suitability);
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
		// Before any other work: a disabled bridge pays no store read, no template scan and no shape
		// resolution. It needs Forms, Latte and the discovery store for its template->renderer links.
		if (!$this->enabled) {
			return [];
		}

		$scope->trackValueDependency(RerunValueExtension::class, self::class);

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
				// what may render this template, and a name absent from a subset is absent from nothing:
				// no certain verdict, only what the forms that did resolve contradict (MacroVerdict::possibly()).
				// Same discipline as lookup()'s UNRESOLVED answer, one level up: there the analyser could
				// not enumerate a form's names, here it could not reach the form at all.
				$forms = $this->pairing->formsFor($relPath, $formName);
				if ($forms === []) {
					continue;
				}

				$unresolved = $this->pairing->unresolvedRenderers($relPath, $formName);
				foreach ($site->getReferences() as $reference) {
					$rowsProven = self::rowsProven($rowKeys[$relPath] ?? [], $reference);
					$verdict = $unresolved === [] ? $this->verdict->of($forms, $reference, $rowsProven) : null;
					$name = $reference->getName();
					if ($verdict === null) {
						foreach ($this->verdict->possibly($forms, $unresolved, $reference, $rowsProven) as $possibly) {
							assert($name !== null);
							$errors[] = self::possiblyError(
								$possibly,
								self::dottedPath($reference->getContainerPath(), $name),
								$formName,
								$file,
								$reference->getLine(),
							);
						}

						continue;
					}

					assert($name !== null);
					$containerPath = $reference->getContainerPath();
					if ($verdict[0] === MacroVerdict::ABSENT) {
						$errors[] = self::unknownControl(
							self::dottedPath($containerPath, $name),
							$formName,
							$verdict[1],
							$file,
							$reference->getLine(),
						);

						continue;
					}

					$mismatch = $verdict[1];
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
	 * @param array{MacroVerdict::POSSIBLY_ABSENT, Evidence}|array{MacroVerdict::POSSIBLY_MISMATCH, Evidence, Mismatch} $possibly
	 */
	private static function possiblyError(
		array $possibly,
		string $path,
		string $formName,
		string $file,
		int $line
	): IdentifierRuleError
	{
		$evidence = $possibly[1];
		$why = [];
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

		if ($evidence['lacking'] !== []) {
			$why[] = sprintf('It is missing on %s.', self::formsOf($evidence['lacking']));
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

		if ($mismatch === null) {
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
