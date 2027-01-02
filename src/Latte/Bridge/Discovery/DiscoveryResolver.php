<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Discovery;

use Nette\Application\Helpers;
use Nette\Application\IPresenterFactory;
use Nette\Application\PresenterFactory;
use Nette\Application\UI\Presenter as UiPresenter;
use Nette\DI\Container;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\SetFileFact;
use OriPhpstan\Nette\Support\ContainerLoader;
use OriPhpstan\Nette\Support\NamedPath;
use OriPhpstan\Nette\Support\NetteInstalledVersions;
use OriPhpstan\Nette\Support\PropertyDefaults;
use OriPhpstan\Trace\Support\FileReplacement;
use PhpParser\Node;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeFinder;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\MixedType;
use ReflectionClass;
use ReflectionProperty;
use Throwable;
use function array_diff_key;
use function array_merge;
use function array_shift;
use function array_values;
use function count;
use function explode;
use function in_array;
use function is_array;
use function is_dir;
use function is_file;
use function is_string;
use function ltrim;
use function preg_match;
use function preg_replace;
use function realpath;
use function str_replace;
use function strlen;
use function strncmp;
use function substr;
use function version_compare;
use const DIRECTORY_SEPARATOR;

/**
 * @phpstan-type SetFileEntry array{kind: SetFileFact::KIND_*, path: string|null, certainty: Certainty::*, line: int, phase: MutationFact::PHASE_*, effectiveness: MutationFact::EFFECTIVE_*, scope: 'view'|'class'|'open', scopeView: string|null, conventionMethod: string|null, conventionPath: string|null, method: string|null, unreachable?: bool, chosen?: bool}
 * @phpstan-type MappingValue array<string, array{string, string, string}>
 * @phpstan-type EntryCandidate array{scopeView: string|null, path: string|null, fallbackPath: string|null, kind: CandidatePath::KIND_SET_FILE|CandidatePath::KIND_CONVENTION, chosen: bool, unreachable: bool}
 */
final class DiscoveryResolver
{

	/** The opaque reason prefix for a presenter no configured mapping reverse-maps; the class name follows. */
	public const UNRESOLVED_PRESENTER_REASON = 'presenter name unresolved: no mapping reverse-maps class ';

	/** The opaque reason prefix for an abstract class whose convention method is abstract; "<method> on <class>" follows. */
	public const ABSTRACT_CONVENTION_REASON = 'abstract convention method ';

	public const DYNAMIC_LAYOUT_REASON = 'setLayout argument is not statically resolvable';

	private const FORMAT_TEMPLATE_FILES_METHOD = 'formatTemplateFiles';

	private const FORMAT_LAYOUT_TEMPLATE_FILES_METHOD = 'formatLayoutTemplateFiles';

	private ?string $containerLoaderFile;

	private ContainerLoader $containerLoader;

	private ?Parser $parser;

	private ?PropertyDefaults $propertyDefaults;

	/** @var array<string, string|array<string, string>> */
	private array $formulas;

	private string $projectRootPath;

	private bool $mappingResolved = false;

	/** @var MappingValue|null */
	private ?array $mapping = null;

	private FileReplacement $replacement;

	/**
	 * @param array<string, string|array<string, string>> $formulas
	 */
	public function __construct(
		?string $containerLoaderFile,
		array $formulas,
		string $projectRootPath,
		?ContainerLoader $containerLoader = null,
		?Parser $parser = null,
		?FileReplacement $replacement = null,
		?PropertyDefaults $propertyDefaults = null
	)
	{
		$this->propertyDefaults = $propertyDefaults;
		$this->replacement = $replacement ?? new FileReplacement();
		$this->parser = $parser;
		$this->containerLoaderFile = $containerLoaderFile;
		$this->formulas = $formulas;
		$this->containerLoader = $containerLoader ?? new ContainerLoader();

		$real = realpath($projectRootPath);
		$this->projectRootPath = $real === false ? $projectRootPath : $real;
	}

	/**
	 * Whether nette/application looks for the templates next to a presenter without a templates/ directory (3.2.3+).
	 */
	private static function sameDirectoryTemplates(): bool
	{
		$application = NetteInstalledVersions::get()->getVersion('nette/application');

		return $application !== null && version_compare($application, '3.2.3', '>=');
	}

	/**
	 * The configured formula assignment map, a configuration input the PhpFactsCache envelope compares by value.
	 *
	 * @return array<string, string|array<string, string>>
	 */
	public function getFormulas(): array
	{
		return $this->formulas;
	}

	/**
	 * The application's presenter mapping, read through the container loader; the PhpFactsCache envelope compares it.
	 *
	 * @return MappingValue|null null where the loader gives no PresenterFactory, making every presenter's discovery opaque
	 */
	public function resolveMapping(): ?array
	{
		if (!$this->mappingResolved) {
			$this->mappingResolved = true;
			$this->mapping = $this->doResolveMapping();
		}

		return $this->mapping;
	}

	/**
	 * @param list<string> $viewNames
	 * @param list<SetFileEntry> $setFileEntries
	 * @param list<string|null> $layouts
	 * @param array<string, bool> $formulaViews
	 */
	public function resolve(
		ClassReflection $entryClass,
		bool $presenter,
		array $viewNames,
		array $setFileEntries,
		array $layouts,
		array $formulaViews = []
	): DiscoveryFact
	{
		$classFile = $this->projectFileOf($entryClass);
		if ($classFile === null) {
			return new DiscoveryFact([], [], [], []); // @codeCoverageIgnore PHPStan reflects every class with a file
		}

		// Each probe is recorded under (path, kind) with the function the envelope re-probes it with.
		/** @var array<string, array{path: string, kind: DiscoveryFact::PROBE_*, result: bool|string}> $existence */
		$existence = [];
		$probeFile = static function (string $path) use (&$existence): bool {
			$result = NamedPath::isFile($path);
			$existence[$path . "\0" . DiscoveryFact::PROBE_FILE] = [
				'path' => $path,
				'kind' => DiscoveryFact::PROBE_FILE,
				'result' => $result,
			];

			return $result;
		};
		$probeDir = static function (string $path) use (&$existence): bool {
			$result = NamedPath::isDirectory($path);
			$existence[$path . "\0" . DiscoveryFact::PROBE_DIR] = [
				'path' => $path,
				'kind' => DiscoveryFact::PROBE_DIR,
				'result' => $result,
			];

			return $result;
		};
		$probeListing = static function (string $path) use (&$existence): array {
			$names = TemplateDirectoryListing::names($path);
			$existence[$path . "\0" . DiscoveryFact::PROBE_LISTING] = [
				'path' => $path,
				'kind' => DiscoveryFact::PROBE_LISTING,
				'result' => TemplateDirectoryListing::digestOf($names),
			];

			return $names;
		};

		/** @var list<array{reason: string, line: int|null}> $opaques */
		$opaques = [];

		$presenterSegment = null;
		$viewFormula = null;
		$layoutCandidates = [];

		if ($presenter) {
			$name = $this->presenterNameFor($entryClass->getName());
			if ($name === null) {
				$opaques[] = [
					'reason' => self::UNRESOLVED_PRESENTER_REASON . $entryClass->getName(),
					'line' => null,
				];
			} else {
				[$module, $presenterSegment] = Helpers::splitName($name);

				$viewFormula = $this->recognizedFormula(
					$entryClass,
					self::FORMAT_TEMPLATE_FILES_METHOD,
					FormulaVocabulary::VENDOR_TWO_CANDIDATE,
					FormulaVocabulary::VIEW_FORMULAS,
					$opaques,
				);

				$layoutFormula = $this->recognizedFormula(
					$entryClass,
					self::FORMAT_LAYOUT_TEMPLATE_FILES_METHOD,
					FormulaVocabulary::VENDOR_LAYOUT_WALK,
					[FormulaVocabulary::VENDOR_LAYOUT_WALK],
					$opaques,
				);
				if ($layoutFormula !== null) {
					// The default layout and each one a setLayout() sets: each its own list, its first existing file chosen.
					foreach (array_merge(['layout'], $layouts) as $layout) {
						if ($layout === null) {
							$opaques[] = ['reason' => self::DYNAMIC_LAYOUT_REASON, 'line' => null];

							continue;
						}

						$layoutCandidates = array_merge($layoutCandidates, $this->layoutCandidatePaths(
							FormulaVocabulary::layoutCandidates(
								$classFile,
								$module,
								$presenterSegment,
								$probeDir,
								self::sameDirectoryTemplates(),
								$layout === '' ? 'layout' : $layout,
							),
							$probeFile,
						));
					}
				}
			}
		}

		$entryCandidates = $this->entryCandidates($entryClass, $presenter, $setFileEntries, $opaques);

		$viewCandidates = $this->assembleViewCandidates(
			$presenter,
			self::withFileDerivedViews(
				$viewNames,
				$formulaViews,
				$viewFormula,
				$classFile,
				$presenterSegment,
				$probeDir,
				$probeListing,
			),
			$entryCandidates,
			$formulaViews,
			$viewFormula,
			$classFile,
			$presenterSegment,
			$probeFile,
			$probeDir,
		);

		// A call site is one hole, however many of the ways into the class run it.
		$distinct = [];
		foreach ($opaques as $opaque) {
			$distinct[$opaque['reason'] . "\0" . $opaque['line']] = $opaque;
		}

		return new DiscoveryFact($viewCandidates, $layoutCandidates, array_values($distinct), array_values($existence));
	}

	/**
	 * The views a presenter's template files give where its formula would put them, with the probes reading them.
	 *
	 * @return array{views: list<string>, probes: list<array{path: string, kind: DiscoveryFact::PROBE_*, result: bool|string}>}
	 */
	public function offeredViews(ClassReflection $entryClass): array
	{
		$classFile = $this->projectFileOf($entryClass);
		$name = $classFile === null ? null : $this->presenterNameFor($entryClass->getName());
		if ($classFile === null || $name === null) {
			return ['views' => [], 'probes' => []];
		}

		$opaques = [];
		$viewFormula = $this->recognizedFormula(
			$entryClass,
			self::FORMAT_TEMPLATE_FILES_METHOD,
			FormulaVocabulary::VENDOR_TWO_CANDIDATE,
			FormulaVocabulary::VIEW_FORMULAS,
			$opaques,
		);
		if ($viewFormula === null) {
			return ['views' => [], 'probes' => []];
		}

		$probes = [];
		$offered = FormulaVocabulary::offeredViews(
			$viewFormula,
			$classFile,
			Helpers::splitName($name)[1],
			static function (string $path) use (&$probes): bool {
				$result = is_dir($path);
				$probes[] = ['path' => $path, 'kind' => DiscoveryFact::PROBE_DIR, 'result' => $result];

				return $result;
			},
			static function (string $path) use (&$probes): array {
				$names = TemplateDirectoryListing::names($path);
				$probes[] = [
					'path' => $path,
					'kind' => DiscoveryFact::PROBE_LISTING,
					'result' => TemplateDirectoryListing::digestOf($names),
				];

				return $names;
			},
			self::sameDirectoryTemplates(),
		);

		return ['views' => $offered ?? [], 'probes' => $probes];
	}

	/**
	 * The files formatTemplateFiles() of the presenter lists for the view when it runs under the name.
	 *
	 * @return list<string>|null null where the presenter's formula is not known
	 */
	public function viewTemplates(ClassReflection $presenter, string $name, string $view): ?array
	{
		$classFile = $this->projectFileOf($presenter);
		if ($classFile === null) {
			return null; // @codeCoverageIgnore PHPStan reflects every class with a file
		}

		$opaques = [];
		$formula = $this->recognizedFormula(
			$presenter,
			self::FORMAT_TEMPLATE_FILES_METHOD,
			FormulaVocabulary::VENDOR_TWO_CANDIDATE,
			FormulaVocabulary::VIEW_FORMULAS,
			$opaques,
		);
		if ($formula === null) {
			return null;
		}

		/** @var FormulaVocabulary::VENDOR_TWO_CANDIDATE|FormulaVocabulary::SAMEDIR_SINGLE $formula */
		return FormulaVocabulary::viewCandidates(
			$formula,
			$classFile,
			Helpers::splitName($name)[1],
			$view,
			static fn (string $path): bool => is_dir($path),
			self::sameDirectoryTemplates(),
		);
	}

	/**
	 * The view names with the views of the template files where the presenter's formula would put them; unchanged
	 * where every path rendering the own template renders a file a setFile() set.
	 *
	 * @param list<string> $viewNames
	 * @param array<string, bool> $formulaViews
	 * @param callable(string): bool $probeDir
	 * @param callable(string): list<string> $probeListing
	 * @return list<string>
	 */
	private static function withFileDerivedViews(
		array $viewNames,
		array $formulaViews,
		?string $viewFormula,
		string $classFile,
		?string $presenterSegment,
		callable $probeDir,
		callable $probeListing
	): array
	{
		if ($viewFormula === null || $presenterSegment === null) {
			return $viewNames;
		}

		if ($formulaViews !== [] && !in_array(true, $formulaViews, true)) {
			return $viewNames;
		}

		$offered = FormulaVocabulary::offeredViews(
			$viewFormula,
			$classFile,
			$presenterSegment,
			$probeDir,
			$probeListing,
			self::sameDirectoryTemplates(),
		);
		if ($offered === null) {
			return $viewNames; // @codeCoverageIgnore every view formula has an inverse
		}

		foreach ($offered as $view) {
			if (!in_array($view, $viewNames, true)) {
				$viewNames[] = $view;
			}
		}

		return $viewNames;
	}

	/**
	 * Candidate seeds of the setFile entries: a 'view' scoped seed lands only on its view, any other on every view,
	 * chosen where a path renders the file it sets.
	 *
	 * @param list<SetFileEntry> $setFileEntries
	 * @param list<array{reason: string, line: int|null}> $opaques
	 * @return list<EntryCandidate>
	 */
	private function entryCandidates(
		ClassReflection $entryClass,
		bool $presenter,
		array $setFileEntries,
		array &$opaques
	): array
	{
		$candidates = [];
		foreach ($setFileEntries as $entry) {
			$chosen = $entry['chosen'] ?? false;
			$scopeView = $presenter && $entry['scope'] === 'view' ? $entry['scopeView'] : null;

			if ($entry['kind'] === SetFileFact::KIND_LITERAL) {
				$candidates[] = [
					'scopeView' => $scopeView,
					'path' => $entry['path'],
					'fallbackPath' => null,
					'kind' => CandidatePath::KIND_SET_FILE,
					'chosen' => $chosen,
					'unreachable' => $entry['unreachable'] ?? false,
				];

				continue;
			}

			if ($entry['kind'] === SetFileFact::KIND_CONVENTION) {
				$conventionPaths = $this->conventionPathsFor(
					$entryClass,
					$entry['conventionMethod'],
					$entry['conventionPath'],
					$entry['line'],
					$opaques,
				);
				$candidates[] = [
					'scopeView' => $scopeView,
					'path' => $conventionPaths['path'],
					'fallbackPath' => $conventionPaths['fallbackPath'],
					'kind' => CandidatePath::KIND_CONVENTION,
					'chosen' => $chosen,
					'unreachable' => $entry['unreachable'] ?? false,
				];

				continue;
			}

			$opaques[] = [
				'reason' => 'setFile argument is not statically resolvable',
				'line' => $entry['line'],
			];
			$candidates[] = [
				'scopeView' => $scopeView,
				'path' => null,
				'fallbackPath' => null,
				'kind' => CandidatePath::KIND_SET_FILE,
				'chosen' => $chosen,
				'unreachable' => $entry['unreachable'] ?? false,
			];
		}

		return $candidates;
	}

	/**
	 * @param list<string> $viewNames
	 * @param list<EntryCandidate> $entryCandidates
	 * @param array<string, bool> $formulaViews
	 * @param callable(string): bool $probeFile
	 * @param callable(string): bool $probeDir
	 * @return array<array-key, list<CandidatePath>>
	 */
	private function assembleViewCandidates(
		bool $presenter,
		array $viewNames,
		array $entryCandidates,
		array $formulaViews,
		?string $viewFormula,
		string $classFile,
		?string $presenterSegment,
		callable $probeFile,
		callable $probeDir
	): array
	{
		// Controls and a viewless presenter's class-level writes go to the '' bucket.
		if ($viewNames === []) {
			$viewNames = $entryCandidates === [] ? [] : [''];
		}

		$viewCandidates = [];
		foreach ($viewNames as $view) {
			$list = [];
			foreach ($entryCandidates as $candidate) {
				if (
					$candidate['path'] === null
					|| ($candidate['scopeView'] !== null && $candidate['scopeView'] !== $view)
				) {
					continue;
				}

				// A file set where no path reaches was meant to be rendered: it stays linked, and no render reaches it.
				$chosen = $candidate['chosen'] || $candidate['unreachable'];
				$exists = $probeFile($candidate['path']);

				if ($candidate['fallbackPath'] === null) {
					$list[] = new CandidatePath(
						self::relativized($candidate['path'], $this->projectRootPath),
						$exists,
						$chosen,
						$candidate['kind'],
					);

					continue;
				}

				// As the shared-fallback locators choose: the derived path when it is a file, else an existing fallback.
				$fallbackExists = $probeFile($candidate['fallbackPath']);
				$list[] = new CandidatePath(
					self::relativized($candidate['path'], $this->projectRootPath),
					$exists,
					$chosen && ($exists || !$fallbackExists),
					$candidate['kind'],
				);
				$list[] = new CandidatePath(
					self::relativized($candidate['fallbackPath'], $this->projectRootPath),
					$fallbackExists,
					$chosen && !$exists && $fallbackExists,
					$candidate['kind'],
				);
			}

			// The formula's file is what a path rendering the own template with no file set renders; a view no path
			// renders keeps it, a view every path renders with a file set does not.
			if (
				$presenter
				&& $view !== ''
				&& ($formulaViews[$view] ?? true)
				&& $viewFormula !== null
				&& $presenterSegment !== null
			) {
				/** @var FormulaVocabulary::VENDOR_TWO_CANDIDATE|FormulaVocabulary::SAMEDIR_SINGLE $viewFormula */
				$paths = FormulaVocabulary::viewCandidates(
					$viewFormula,
					$classFile,
					$presenterSegment,
					$view,
					$probeDir,
					self::sameDirectoryTemplates(),
				);
				$chosenTaken = false;
				foreach ($paths as $path) {
					$exists = $probeFile($path);
					$chosen = !$chosenTaken && $exists;
					$chosenTaken = $chosenTaken || $chosen;
					$list[] = new CandidatePath(
						self::relativized($path, $this->projectRootPath),
						$exists,
						$chosen,
						CandidatePath::KIND_FORMULA,
					);
				}
			}

			$viewCandidates[$view] = $list;
		}

		return $viewCandidates;
	}

	/**
	 * The formula configured for the declaring class (or trait) of the method the entry class resolves the name to.
	 *
	 * @param list<string> $applicableFormulas
	 * @param list<array{reason: string, line: int|null}> $opaques
	 */
	private function recognizedFormula(
		ClassReflection $entryClass,
		string $methodName,
		string $vendorFormula,
		array $applicableFormulas,
		array &$opaques
	): ?string
	{
		$resolved = self::declaringIdentity($entryClass, $methodName);
		if ($resolved === null) {
			// @codeCoverageIgnoreStart a presenter inherits both methods from Presenter
			$opaques[] = [
				'reason' => "$methodName is not resolvable on " . $entryClass->getName(),
				'line' => null,
			];

			return null;
			// @codeCoverageIgnoreEnd
		}

		$identity = $resolved['identity'];
		if ($identity === UiPresenter::class) {
			return $vendorFormula;
		}

		$entry = $this->formulas[$identity] ?? null;
		if ($entry === null) {
			$opaques[] = [
				'reason' => "$methodName override declared by $identity has no assigned discovery formula",
				'line' => null,
			];

			return null;
		}

		$assignment = self::normalizedAssignment($entry);
		if ($assignment === null) {
			$opaques[] = [
				'reason' => "invalid discovery formula assignment for $identity",
				'line' => null,
			];

			return null;
		}

		$assigned = $assignment['formula'];
		if (
			$assignment['sharedFallback'] !== null
			&& $assigned !== FormulaVocabulary::DIRNAME_TEMPLATES_LCFIRST_FALLBACK
		) {
			$opaques[] = [
				'reason' => "formula $assigned assigned to $identity does not take a sharedFallback",
				'line' => null,
			];

			return null;
		}

		if (
			$assignment['nameProperty'] !== null
			&& !in_array($assigned, FormulaVocabulary::NAME_PROPERTY_FORMULAS, true)
		) {
			$opaques[] = [
				'reason' => "formula $assigned assigned to $identity does not take a nameProperty",
				'line' => null,
			];

			return null;
		}

		if (!in_array($assigned, $applicableFormulas, true)) {
			$reason = FormulaVocabulary::isKnown($assigned)
				? "formula $assigned assigned to $identity is not applicable to $methodName"
				: "unknown discovery formula $assigned assigned to $identity";
			$opaques[] = ['reason' => $reason, 'line' => null];

			return null;
		}

		return $assigned;
	}

	/**
	 * @param list<array{reason: string, line: int|null}> $opaques
	 * @return array{path: string|null, fallbackPath: string|null}
	 */
	private function conventionPathsFor(
		ClassReflection $entryClass,
		?string $conventionMethod,
		?string $conventionPath,
		int $line,
		array &$opaques
	): array
	{
		$none = ['path' => null, 'fallbackPath' => null];

		if ($conventionMethod === null) {
			$opaques[] = [
				'reason' => 'convention setFile argument method is not statically named',
				'line' => $line,
			];

			return $none;
		}

		$resolved = self::declaringIdentity($entryClass, $conventionMethod);
		if ($resolved === null) {
			$opaques[] = [
				'reason' => "convention method $conventionMethod is not resolvable on " . $entryClass->getName(),
				'line' => $line,
			];

			return $none;
		}

		$identity = $resolved['identity'];
		$entry = $this->formulas[$identity] ?? null;
		if ($entry === null && $conventionPath !== null) {
			return ['path' => $conventionPath, 'fallbackPath' => null];
		}

		if ($entry === null && $resolved['abstract']) {
			$opaques[] = [
				'reason' => self::ABSTRACT_CONVENTION_REASON . "$conventionMethod on " . $entryClass->getName(),
				'line' => $line,
			];

			return $none;
		}

		if ($entry === null) {
			$opaques[] = [
				'reason' => "convention method $conventionMethod declared by $identity has no assigned discovery formula",
				'line' => $line,
			];

			return $none;
		}

		$assignment = self::normalizedAssignment($entry);
		if ($assignment === null) {
			$opaques[] = [
				'reason' => "invalid discovery formula assignment for $identity",
				'line' => $line,
			];

			return $none;
		}

		$assigned = $assignment['formula'];
		$sharedFallback = $assignment['sharedFallback'];
		if ($sharedFallback !== null && $assigned !== FormulaVocabulary::DIRNAME_TEMPLATES_LCFIRST_FALLBACK) {
			$opaques[] = [
				'reason' => "formula $assigned assigned to $identity does not take a sharedFallback",
				'line' => $line,
			];

			return $none;
		}

		$nameProperty = $assignment['nameProperty'];
		if ($nameProperty !== null && !in_array($assigned, FormulaVocabulary::NAME_PROPERTY_FORMULAS, true)) {
			$opaques[] = [
				'reason' => "formula $assigned assigned to $identity does not take a nameProperty",
				'line' => $line,
			];

			return $none;
		}

		if (!in_array($assigned, FormulaVocabulary::CONVENTION_FORMULAS, true)) {
			$reason = FormulaVocabulary::isKnown($assigned)
				? "formula $assigned assigned to $identity is not applicable to convention method $conventionMethod"
				: "unknown discovery formula $assigned assigned to $identity";
			$opaques[] = ['reason' => $reason, 'line' => $line];

			return $none;
		}

		$classFile = $this->projectFileOf($entryClass);
		if ($classFile === null) {
			return $none; // @codeCoverageIgnore resolve() answers a class of no file before
		}

		$shortName = $entryClass->getNativeReflection()->getShortName();

		if ($assigned === FormulaVocabulary::DIRNAME_TEMPLATES_LCFIRST_FALLBACK) {
			if ($sharedFallback === null) {
				$opaques[] = [
					'reason' => "formula $assigned assigned to $identity requires a sharedFallback",
					'line' => $line,
				];

				return $none;
			}

			if ($resolved['file'] === null) {
				// @codeCoverageIgnoreStart the methods of a template-rendering class are declared in files
				$opaques[] = [
					'reason' => "convention method $conventionMethod declared by $identity has no resolvable file",
					'line' => $line,
				];

				return $none;
				// @codeCoverageIgnoreEnd
			}

			return [
				'path' => FormulaVocabulary::conventionCandidate(
					FormulaVocabulary::DIRNAME_TEMPLATES_LCFIRST,
					$classFile,
					$shortName,
				),
				'fallbackPath' => FormulaVocabulary::conventionFallbackCandidate(
					$this->replacement->toProject($resolved['file']),
					$sharedFallback,
				),
			];
		}

		if ($assigned === FormulaVocabulary::DIRNAME_PROPERTY_LCFIRST && $nameProperty === null) {
			$opaques[] = [
				'reason' => "formula $assigned assigned to $identity requires a nameProperty",
				'line' => $line,
			];

			return $none;
		}

		if ($nameProperty !== null) {
			// Off the entry class: a subclass overriding the default while inheriting the method names its own template.
			$native = $entryClass->getNativeReflection();
			if (!$native->hasProperty($nameProperty)) {
				$opaques[] = [
					'reason' => "name property $nameProperty of formula $assigned is not declared on "
						. $entryClass->getName(),
					'line' => $line,
				];

				return $none;
			}

			$property = $native->getProperty($nameProperty);
			if (!$property->hasDefaultValue()) {
				$opaques[] = [
					'reason' => "name property $nameProperty on " . $entryClass->getName()
						. ' is declared without a default value',
					'line' => $line,
				];

				return $none;
			}

			$default = $this->propertyDefaults !== null ? $this->propertyDefaults->typeOf($property) : new MixedType();
			$strings = $default->getConstantStrings();
			if (!$default->isNull()->yes() && count($strings) !== 1) {
				$opaques[] = [
					'reason' => "name property $nameProperty on " . $entryClass->getName()
						. ' has a default that is neither a string nor null',
					'line' => $line,
				];

				return $none;
			}

			$name = $strings !== [] ? $strings[0]->getValue() : null;
			if ($assigned === FormulaVocabulary::DIRNAME_PROPERTY_LCFIRST) {
				return [
					'path' => FormulaVocabulary::conventionPropertyCandidate($classFile, $name),
					'fallbackPath' => null,
				];
			}

			$inConstructor = $this->constructorName($entryClass, $nameProperty);
			if ($inConstructor === false) {
				$opaques[] = [
					'reason' => "name property $nameProperty on " . $entryClass->getName()
						. ' is assigned a value that is no string literal in the constructor',
					'line' => $line,
				];

				return $none;
			}

			$name = $inConstructor ?? $name;
			if ($name !== null && $name !== '') {
				$shortName = $name;
			}
		}

		/** @var FormulaVocabulary::DIRNAME_LCFIRST|FormulaVocabulary::DIRNAME_TEMPLATES_LCFIRST $assigned */
		return [
			'path' => FormulaVocabulary::conventionCandidate($assigned, $classFile, $shortName),
			'fallbackPath' => null,
		];
	}

	/**
	 * The string literal the constructor assigns to the property in its own statements.
	 *
	 * @return string|false|null false for an assignment of another value, null for none
	 */
	private function constructorName(ClassReflection $class, string $property)
	{
		$constructor = $class->getNativeReflection()->getConstructor();
		$file = $constructor === null ? false : $constructor->getFileName();
		if ($this->parser === null || $constructor === null || $file === false) {
			return null;
		}

		try {
			$nodes = $this->parser->parseFile($file);
		} catch (ParserErrorsException $exception) {
			return null;
		}

		$line = $constructor->getStartLine();
		$method = (new NodeFinder())->findFirst(
			$nodes,
			static fn (Node $node): bool => $node instanceof ClassMethod
				&& $node->name->toLowerString() === '__construct'
				&& $node->getStartLine() === $line,
		);

		$name = null;
		foreach ($method instanceof ClassMethod ? $method->stmts ?? [] : [] as $statement) {
			if (
				!$statement instanceof Expression
				|| !$statement->expr instanceof Assign
				|| !$statement->expr->var instanceof PropertyFetch
				|| !$statement->expr->var->var instanceof Variable
				|| $statement->expr->var->var->name !== 'this'
				|| !$statement->expr->var->name instanceof Identifier
				|| $statement->expr->var->name->name !== $property
			) {
				continue;
			}

			$value = $statement->expr->expr;
			if (!$value instanceof String_) {
				return false;
			}

			$name = $value->value;
		}

		return $name;
	}

	/**
	 * @param string|array<string, string> $entry
	 * @return array{formula: string, sharedFallback: string|null, nameProperty: string|null}|null
	 */
	private static function normalizedAssignment($entry): ?array
	{
		if (is_string($entry)) {
			return ['formula' => $entry, 'sharedFallback' => null, 'nameProperty' => null];
		}

		if (array_diff_key($entry, ['formula' => null, 'sharedFallback' => null, 'nameProperty' => null]) !== []) {
			return null;
		}

		$formula = $entry['formula'] ?? null;
		if ($formula === null) {
			return null;
		}

		return [
			'formula' => $formula,
			'sharedFallback' => $entry['sharedFallback'] ?? null,
			'nameProperty' => $entry['nameProperty'] ?? null,
		];
	}

	/**
	 * @return array{identity: string, file: string|null, abstract: bool}|null
	 */
	private static function declaringIdentity(ClassReflection $entryClass, string $methodName): ?array
	{
		$native = $entryClass->getNativeReflection();
		if (!$native->hasMethod($methodName)) {
			return null;
		}

		$method = $native->getMethod($methodName);
		$declaring = $method->getDeclaringClass();

		$methodFile = $method->getFileName();
		$declaringFile = $declaring->getFileName();
		if ($methodFile !== false && $declaringFile !== false && $methodFile !== $declaringFile) {
			$trait = self::declaringTrait($declaring, $methodName, $methodFile);
			if ($trait !== null) {
				return ['identity' => $trait, 'file' => $methodFile, 'abstract' => $method->isAbstract()];
			}
		}

		return [
			'identity' => $declaring->getName(),
			'file' => $methodFile === false ? null : $methodFile,
			'abstract' => $method->isAbstract(),
		];
	}

	/** The file templates of the class are looked up beside. */
	private function projectFileOf(ClassReflection $class): ?string
	{
		$file = $class->getFileName();

		return $file === null ? null : $this->replacement->toProject($file);
	}

	/**
	 * @param ReflectionClass<object> $class
	 */
	private static function declaringTrait(ReflectionClass $class, string $methodName, string $methodFile): ?string
	{
		foreach ($class->getTraits() as $trait) {
			if ($trait->getFileName() === $methodFile && $trait->hasMethod($methodName)) {
				return $trait->getName();
			}

			$nested = self::declaringTrait($trait, $methodName, $methodFile);
			if ($nested !== null) {
				return $nested;
			}
		}

		return null;
	}

	/**
	 * @param list<string> $paths
	 * @param callable(string): bool $probeFile
	 * @return list<CandidatePath>
	 */
	private function layoutCandidatePaths(array $paths, callable $probeFile): array
	{
		$candidates = [];
		$chosenTaken = false;
		foreach ($paths as $path) {
			$exists = $probeFile($path);
			$chosen = !$chosenTaken && $exists;
			if ($chosen) {
				$chosenTaken = true;
			}

			$candidates[] = new CandidatePath(
				self::relativized($path, $this->projectRootPath),
				$exists,
				$chosen,
				CandidatePath::KIND_LAYOUT,
			);
		}

		return $candidates;
	}

	/**
	 * The presenter name of a class, as PresenterFactory::unformatPresenterClass() gives it.
	 *
	 * @return string|null null where the name does not format back to the identical class
	 */
	private function presenterNameFor(string $class): ?string
	{
		$mapping = $this->resolveMapping();
		if ($mapping === null) {
			return null;
		}

		$class = ltrim($class, '\\');

		foreach ($mapping as $moduleKey => $mask) {
			$mask = str_replace(['\\', '*'], ['\\\\', '(\w+)'], $mask);
			if (preg_match("#^\\\\?$mask[0]((?:$mask[1])*)$mask[2]$#Di", $class, $matches) !== 1) {
				continue;
			}

			$name = ($moduleKey === '*' ? '' : $moduleKey . ':')
				. preg_replace("#$mask[1]#iA", '$1:', $matches[1]) . $matches[3];

			if (ltrim(self::formatPresenterClass($name, $mapping), '\\') === $class) {
				return $name;
			}
		}

		return null;
	}

	/**
	 * @param MappingValue $mapping
	 */
	private static function formatPresenterClass(string $name, array $mapping): string
	{
		$parts = explode(':', $name);
		$mask = isset($parts[1], $mapping[$parts[0]])
			? $mapping[array_shift($parts)]
			: ($mapping['*'] ?? ['', '*Module\\', '*Presenter']);

		while (($part = array_shift($parts)) !== null && $part !== '') {
			$mask[0] .= str_replace('*', $part, $mask[$parts === [] ? 2 : 1]);
		}

		return $mask[0];
	}

	/**
	 * @return MappingValue|null
	 */
	private function doResolveMapping(): ?array
	{
		if ($this->containerLoaderFile === null || !is_file($this->containerLoaderFile)) {
			return null;
		}

		try {
			$containers = $this->containerLoader->load($this->containerLoaderFile);
		} catch (Throwable $e) {
			return null;
		}

		if ($containers instanceof Container) {
			$containers = ['default' => $containers];
		}

		if (!is_array($containers)) {
			return null;
		}

		foreach ($containers as $container) {
			if (!$container instanceof Container) {
				continue;
			}

			$mapping = self::mappingFromContainer($container);
			if ($mapping !== null) {
				return $mapping;
			}
		}

		return null;
	}

	/**
	 * @return MappingValue|null
	 */
	private static function mappingFromContainer(Container $container): ?array
	{
		try {
			$factory = $container->getByType(IPresenterFactory::class, false);
		} catch (Throwable $e) {
			return null;
		}

		if (!$factory instanceof PresenterFactory) {
			return null;
		}

		$property = new ReflectionProperty(PresenterFactory::class, 'mapping');
		$property->setAccessible(true);

		return $property->getValue($factory);
	}

	/**
	 * A path as the discovery store names templates: relative to the project root, absolute outside it.
	 */
	public function relativize(string $path): string
	{
		return self::relativized($this->replacement->toProject($path), $this->projectRootPath);
	}

	/**
	 * A path as the discovery store names it, back to an absolute one.
	 */
	public function absolutize(string $path): string
	{
		return strncmp($path, DIRECTORY_SEPARATOR, 1) === 0
			? $path
			: $this->projectRootPath . DIRECTORY_SEPARATOR . $path;
	}

	private static function relativized(string $path, string $projectRootPath): string
	{
		$prefix = $projectRootPath . DIRECTORY_SEPARATOR;
		if (strncmp($path, $prefix, strlen($prefix)) === 0) {
			return (string) substr($path, strlen($prefix));
		}

		return $path;
	}

}
