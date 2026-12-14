<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge;

use function array_map;
use function explode;
use function implode;
use function is_int;
use function is_string;
use function ksort;
use function sort;
use const SORT_STRING;

// One render of a template by a renderer on one path: the path in words, the view and file it renders (when
// way along the path registers it and, when not, why - plus what the path registers only after the render.
/**
 * @phpstan-type Registration array{always: bool, fact: CallableFact, reason: string|null}
 * @phpstan-type Assignment array{always: bool, type: string, reason: string|null}
 * @phpstan-type FileAlternative array{kind: 'literal'|'pattern'|'unknown', path: string}
 * @phpstan-type RenderSite array{file: string, line: int, class: string|null}
 * @phpstan-type ContextCreation array{kind: string, class: string|null, control: string|null, file: string, line: int}
 * @phpstan-type Opening array{type: 'filter'|'function'|'tag'|'variable', reason: CallableFact::OPEN_*, method: string}
 * @phpstan-type RegistrationShape array{always: bool, fact: CallableShape, reason: string|null}
 * @phpstan-type ContextShape array{label: string, view: string|null, file: string|null, conventional: bool, filters: array<string, RegistrationShape>, functions: array<string, RegistrationShape>, openings: list<Opening>, lateFilters: list<string>, lateFunctions: list<string>, variables: array<string, Assignment>, lateVariables: list<string>, alternatives: list<FileAlternative>, engine: bool, tags: array<string, RegistrationShape>, lateTags: list<string>, own: bool, site: array<string, int|string|null>|null, creations: list<array<string, int|string|null>>}
 * @phpstan-import-type CallableShape from CallableFact
 */
final class RenderContextFact
{

	// TemplateFactory::createTemplate(): the class argument, null for the factory's own class.
	public const CREATED_BY_FACTORY = 'factory';

	// A control's own createTemplate(): the class argument, null for the control's own template class.
	public const CREATED_BY_CONTROL = 'control';

	public const CREATED_BY_NEW = 'new';

	// The keys of the site slot the parameter join reads.
	public const PASSED_AT = 'passedAt';

	public const CALLERS = 'callers';

	public const GENERIC = 'generic';

	// A creation whose class the trace cannot name.
	public const CREATED_UNKNOWN = 'unknown';

	private string $label;

	private ?string $view;

	private ?string $file;

	private bool $conventional;

	/** @var array<string, Registration> */
	private array $filters;

	/** @var array<string, Registration> */
	private array $functions;

	/** @var list<Opening> */
	private array $openings;

	/** @var list<string> */
	private array $lateFilters;

	/** @var list<string> */
	private array $lateFunctions;

	/** @var array<string, Assignment> */
	private array $variables;

	/** @var list<string> */
	private array $lateVariables;

	/** @var list<FileAlternative> */
	private array $alternatives;

	private bool $engine;

	/** @var array<string, Registration> */
	private array $tags;

	/** @var list<string> */
	private array $lateTags;

	private bool $own;

	/** @var RenderSite|null */
	private ?array $site;

	/** @var list<ContextCreation> */
	private array $creations;

	private ?string $action;

	private ?string $passedAt;

	/** @var list<string>|null */
	private ?array $callers;

	/** @var list<string>|null */
	private ?array $generic;

	/**
	 * @param array<string, Registration> $filters
	 * @param array<string, Registration> $functions
	 * @param list<Opening> $openings
	 * @param list<string> $lateFilters
	 * @param list<string> $lateFunctions
	 * @param array<string, Assignment> $variables
	 * @param list<string> $lateVariables
	 * @param list<FileAlternative> $alternatives
	 * @param array<string, Registration> $tags
	 * @param list<string> $lateTags
	 * @param RenderSite|null $site
	 * @param list<ContextCreation> $creations
	 * @param list<string>|null $callers
	 * @param list<string>|null $generic
	 */
	public function __construct(
		string $label,
		?string $view,
		?string $file,
		bool $conventional,
		array $filters,
		array $functions,
		array $openings,
		array $lateFilters,
		array $lateFunctions,
		array $variables = [],
		array $lateVariables = [],
		array $alternatives = [],
		bool $engine = false,
		array $tags = [],
		array $lateTags = [],
		bool $own = false,
		?array $site = null,
		array $creations = [],
		?string $action = null,
		?string $passedAt = null,
		?array $callers = null,
		?array $generic = null
	)
	{
		$this->generic = $generic;
		$this->passedAt = $passedAt;
		$this->callers = $callers;
		$this->action = $action;
		$this->own = $own;
		$this->site = $site;
		$this->creations = $creations;
		ksort($tags, SORT_STRING);
		sort($lateTags, SORT_STRING);
		$this->tags = $tags;
		$this->lateTags = $lateTags;
		$this->alternatives = $alternatives;
		$this->engine = $engine;
		ksort($variables, SORT_STRING);
		sort($lateVariables, SORT_STRING);
		$this->variables = $variables;
		$this->lateVariables = $lateVariables;
		ksort($filters, SORT_STRING);
		ksort($functions, SORT_STRING);
		sort($lateFilters, SORT_STRING);
		sort($lateFunctions, SORT_STRING);
		$this->label = $label;
		$this->view = $view;
		$this->file = $file;
		$this->conventional = $conventional;
		$this->filters = $filters;
		$this->functions = $functions;
		$this->openings = self::sortedOpenings($openings);
		$this->lateFilters = $lateFilters;
		$this->lateFunctions = $lateFunctions;
	}

	/**
	 * @param ContextShape $data
	 */
	public static function fromArray(array $data): self
	{
		return new self(
			$data['label'],
			$data['view'],
			$data['file'],
			$data['conventional'],
			self::registrationsFromArray($data['filters']),
			self::registrationsFromArray($data['functions']),
			$data['openings'],
			$data['lateFilters'],
			$data['lateFunctions'],
			$data['variables'],
			$data['lateVariables'],
			$data['alternatives'],
			$data['engine'],
			self::registrationsFromArray($data['tags']),
			$data['lateTags'],
			$data['own'],
			self::siteFromArray($data['site']),
			self::creationsFromArray($data['creations']),
			is_string($data['site']['action'] ?? null) ? $data['site']['action'] : null,
			is_string($data['site'][self::PASSED_AT] ?? null) ? $data['site'][self::PASSED_AT] : null,
			is_string($data['site'][self::CALLERS] ?? null) ? self::callersFromString(
				$data['site'][self::CALLERS],
			) : null,
			is_string($data['site'][self::GENERIC] ?? null) ? self::callersFromString(
				$data['site'][self::GENERIC],
			) : null,
		);
	}

	/**
	 * @param list<array<string, int|string|null>> $creations
	 * @return list<ContextCreation>
	 */
	private static function creationsFromArray(array $creations): array
	{
		$read = [];
		foreach ($creations as $creation) {
			$class = $creation['class'] ?? null;
			$control = $creation['control'] ?? null;
			if (
				!is_string($creation['kind'] ?? null)
				|| !is_string($creation['file'] ?? null)
				|| !is_int($creation['line'] ?? null)
			) {
				continue;
			}

			$read[] = [
				'kind' => $creation['kind'],
				'class' => is_string($class) ? $class : null,
				'control' => is_string($control) ? $control : null,
				'file' => $creation['file'],
				'line' => $creation['line'],
			];
		}

		return $read;
	}

	// The shape keeps the site a plain array: one more nested shape in ContextShape makes PHPStan give up on the facts'
	// whole array shape. A presenter's own context has no site; the slot keeps its entry action instead.

	/**
	 * @param array<string, int|string|null>|null $site
	 * @return RenderSite|null
	 */
	private static function siteFromArray(?array $site): ?array
	{
		if ($site === null || !is_string($site['file'] ?? null) || !is_int($site['line'] ?? null)) {
			return null;
		}

		$class = $site['class'] ?? null;

		return ['file' => $site['file'], 'line' => $site['line'], 'class' => is_string($class) ? $class : null];
	}

	public function getLabel(): string
	{
		return $this->label;
	}

	public function getView(): ?string
	{
		return $this->view;
	}

	public function getFile(): ?string
	{
		return $this->file;
	}

	public function isConventional(): bool
	{
		return $this->conventional;
	}

	/**
	 * @param 'filter'|'function'|'tag' $type
	 * @return array<string, Registration>
	 */
	public function getRegistrations(string $type): array
	{
		if ($type === 'tag') {
			return $this->tags;
		}

		return $type === 'filter' ? $this->filters : $this->functions;
	}

	/**
	 * @return list<Opening>
	 */
	public function getOpenings(): array
	{
		return $this->openings;
	}

	/**
	 * @param 'filter'|'function'|'tag' $type
	 * @return list<string>
	 */
	public function getLate(string $type): array
	{
		if ($type === 'tag') {
			return $this->lateTags;
		}

		return $type === 'filter' ? $this->lateFilters : $this->lateFunctions;
	}

	/**
	 * @return array<string, Assignment>
	 */
	public function getVariables(): array
	{
		return $this->variables;
	}

	// The files a render may name when no single literal does: literals, patterns (`*` for an unknown part of the
	// file name) and an unknown file.

	/**
	 * @return list<FileAlternative>
	 */
	public function getAlternatives(): array
	{
		return $this->alternatives;
	}

	// A render through a Latte\Engine of its own, which no template factory set up: no factory variables, providers or
	// filters of the factory reach it.
	public function isEngine(): bool
	{
		return $this->engine;
	}

	// A render of the renderer's own template ($this->template), not of one it created or an engine of its own.
	public function isOwn(): bool
	{
		return $this->own;
	}

	// The statement rendering the template, in the code of the class it names (null in a function or a script); null
	// for a presenter's template Nette sends.

	/**
	 * @return RenderSite|null
	 */
	public function getSite(): ?array
	{
		return $this->site;
	}

	// The action a presenter's request entered by, for its own template (the view may be another, set by setView()).
	public function getAction(): ?string
	{
		return $this->action;
	}

	// Where the template object rendered was created and of which class (TemplateRegistry::CREATED_*), one per creation
	// the render may render; none for the renderer's own template and an object whose creation the trace did not see.

	/**
	 * @return list<ContextCreation>
	 */
	public function getCreations(): array
	{
		return $this->creations;
	}

	// For a render inside a call made by the way into the renderer's code, of a template object the trace follows from
	// its creation, the site of that call (Callers\MethodCallIndex): the object the call passes.
	public function getPassedAt(): ?string
	{
		return $this->passedAt;
	}

	// For a template object the method received in a parameter, where every call passing it is written - the
	// method's callers in a closed project, or of a private method - when that is all the ways in; null otherwise.

	/**
	 * @return list<string>|null
	 */
	public function getCallers(): ?array
	{
		return $this->callers;
	}

	/**
	 * For a method rendering what its callers pass (@orisai-latte-generic-render), or called by such methods only, the
	 * sites of the calls of it that may run, through those methods.
	 *
	 * @return list<string>|null
	 */
	public function getGeneric(): ?array
	{
		return $this->generic;
	}

	/**
	 * @return list<string>
	 */
	public function getLateVariables(): array
	{
		return $this->lateVariables;
	}

	/**
	 * @return ContextShape
	 */
	public function toArray(): array
	{
		return [
			'label' => $this->label,
			'view' => $this->view,
			'file' => $this->file,
			'conventional' => $this->conventional,
			'filters' => self::registrationsToArray($this->filters),
			'functions' => self::registrationsToArray($this->functions),
			'openings' => $this->openings,
			'lateFilters' => $this->lateFilters,
			'lateFunctions' => $this->lateFunctions,
			'variables' => $this->variables,
			'lateVariables' => $this->lateVariables,
			'alternatives' => $this->alternatives,
			'engine' => $this->engine,
			'tags' => self::registrationsToArray($this->tags),
			'lateTags' => $this->lateTags,
			'own' => $this->own,
			'site' => $this->siteToArray(),
			'creations' => $this->creations,
		];
	}

	// The slot keeps beside the site what the parameter join reads (getPassedAt(), getCallers()), which the siteless
	// facts keep (LatteRenderFactsValueExtension::sitelessKey()).

	/**
	 * @return array<string, int|string|null>|null
	 */
	private function siteToArray(): ?array
	{
		$site = $this->site ?? ($this->action === null ? null : ['action' => $this->action]);
		$parameter = [];
		if ($this->passedAt !== null) {
			$parameter[self::PASSED_AT] = $this->passedAt;
		}

		if ($this->callers !== null) {
			$parameter[self::CALLERS] = implode("\n", $this->callers);
		}

		if ($this->generic !== null) {
			$parameter[self::GENERIC] = implode("\n", $this->generic);
		}

		return $parameter === [] ? $site : ($site ?? []) + $parameter;
	}

	/**
	 * @return list<string>
	 */
	private static function callersFromString(string $callers): array
	{
		return $callers === '' ? [] : explode("\n", $callers);
	}

	/**
	 * @param array<string, Registration> $registrations
	 * @return array<string, RegistrationShape>
	 */
	private static function registrationsToArray(array $registrations): array
	{
		return array_map(
			static fn (array $registration): array => [
				'always' => $registration['always'],
				'fact' => $registration['fact']->toArray(),
				'reason' => $registration['reason'],
			],
			$registrations,
		);
	}

	/**
	 * @param array<string, RegistrationShape> $registrations
	 * @return array<string, Registration>
	 */
	private static function registrationsFromArray(array $registrations): array
	{
		return array_map(
			static fn (array $registration): array => [
				'always' => $registration['always'],
				'fact' => CallableFact::fromArray($registration['fact']),
				'reason' => $registration['reason'],
			],
			$registrations,
		);
	}

	/**
	 * @param list<Opening> $openings
	 * @return list<Opening>
	 */
	private static function sortedOpenings(array $openings): array
	{
		$byKey = [];
		foreach ($openings as $opening) {
			$byKey[$opening['type'] . "\0" . $opening['method'] . "\0" . $opening['reason']] = $opening;
		}

		ksort($byKey, SORT_STRING);
		$sorted = [];
		foreach ($byKey as $opening) {
			$sorted[] = $opening;
		}

		return $sorted;
	}

}
