<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\Tracing;

use Nette\Application\UI\Presenter;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\SetFileFact;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTree;
use OriPhpstan\Nette\NetteTracing\ComponentTree\ComponentTreeModel;
use OriPhpstan\Nette\NetteTracing\HierarchyOverrides;
use OriPhpstan\Nette\NetteTracing\Lifecycle;
use OriPhpstan\Nette\NetteTracing\NetteModel;
use OriPhpstan\Nette\NetteTracing\SmartObjectEvents;
use OriPhpstan\Nette\Support\MagicProperties;
use OriPhpstan\Trace\Compose\Flow;
use OriPhpstan\Trace\Compose\Frame;
use OriPhpstan\Trace\Compose\OpaqueCall;
use OriPhpstan\Trace\Compose\PathState;
use OriPhpstan\Trace\Compose\PositionEffects;
use OriPhpstan\Trace\Compose\TraceHooks;
use OriPhpstan\Trace\Compose\Values;
use OriPhpstan\Trace\Ir\Leaf;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ArrayType;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use ReflectionMethod;
use function array_key_exists;
use function array_keys;
use function array_merge;
use function array_values;
use function assert;
use function count;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function sort;
use function spl_object_id;
use function sprintf;
use function strncmp;
use function strtolower;
use const SORT_STRING;

/**
 * The Latte domain on top of the Nette model: statements register filters and functions on template objects and
 * render them; calls change the action and view or end the request.
 *
 * @phpstan-import-type Creation from TemplateRegistry
 * @phpstan-import-type Write from TemplateRegistry
 */
final class LatteTraceHooks implements TraceHooks, PositionEffects
{

	/** The file setFile() gave the renderer's own template on this path: paths setting different files stay apart. */
	public const VAR_FILE = 'file';

	/** The setFile() site that set the own template's file last, null for the file it was created with. */
	public const VAR_FILE_SITE = 'fileSite';

	/** The file site of a render with a file argument, which renders that file whatever the template's own is. */
	public const FILE_SITE_EXPLICIT = "\0explicit";

	public const FILE_OPAQUE = "\0opaque";

	/** A render with a file argument: a lifecycle site linking that file without setting it. */
	public const SITE_RENDER = 'render';

	/** An assignment to a variable of the renderer's own template: a lifecycle site naming the variable. */
	public const SITE_ASSIGN = 'assign';

	/** A setFile() on the renderer's own template, beside its file site. */
	public const SITE_OWN_FILE = 'ownFile';

	/** The mark of a site in code of a running body no path reaches, after the step of the path that left the body. */
	public const UNREACHABLE = "\0unreachable";

	private const VIEW_MUTATIONS = [
		'setview' => MutationFact::KIND_SET_VIEW,
		'changeaction' => MutationFact::KIND_SET_ACTION,
		'switch' => MutationFact::KIND_SWITCH,
	];

	private const LIFECYCLE_METHODS = [
		'__construct',
		'checkrequirements',
		'startup',
		'beforerender',
		'afterrender',
		'shutdown',
		'render',
	];

	private const REGISTRY_TYPES = [
		TemplateRegistry::VARIABLE,
		TemplateRegistry::FILTER,
		TemplateRegistry::FUNCTION,
		TemplateRegistry::TAG,
	];

	private TemplateEffects $effects;

	private NetteModel $nette;

	private SmartObjectEvents $events;

	private ComponentTreeModel $tree;

	private ?ReflectionMethod $createTemplate;

	private ?HierarchyOverrides $overrides;

	/** @var list<string> */
	private array $readSet = [];

	/** @var array<string, array{string, string, string}> */
	private array $valueDependencies = [];

	/** @var array<string, list<array<string, mixed>>> */
	private array $memo = [];

	/** @var array<string, list<array<string, mixed>>> */
	private array $opaque = [];

	/** @var array<string, bool> */
	private array $handsOver = [];

	/** @var array<string, array<string, array{file: string, line: int}>> */
	private array $anywhereSites = [];

	/** @var array<string, array{fileArgPresent: bool, literalPath: string|null, site: array{file: string, line: int}}> */
	private array $renderSites = [];

	private int $nextObservation = 0;

	/** @var array<int, array{ClassMethod, ClassReflection, string}> */
	private array $bodies = [];

	/** @var array<string, array{kind: MutationFact::KIND_*|self::SITE_RENDER|self::SITE_ASSIGN|self::SITE_OWN_FILE, file: string, line: int, argument: string|null, target: array{kind: SetFileFact::KIND_*, path: string|null, conventionMethod: string|null}|null}> */
	private array $sites = [];

	/** @var array<string, true> */
	private array $replacements = [];

	public function __construct(
		TemplateEffects $effects,
		NetteModel $nette,
		?ReflectionMethod $createTemplate,
		SmartObjectEvents $events,
		ComponentTreeModel $tree,
		?HierarchyOverrides $overrides = null
	)
	{
		$this->overrides = $overrides;
		$this->tree = $tree;
		$this->events = $events;
		$this->effects = $effects;
		$effects->attach($this);
		$this->nette = $nette;
		$this->createTemplate = $createTemplate;
	}

	/**
	 * @return list<string>
	 */
	public function getReadSet(): array
	{
		return [...$this->readSet, ...$this->effects->getTypedFiles()];
	}

	/**
	 * @return list<array{string, string, string}>
	 */
	public function getValueDependencies(): array
	{
		return array_values($this->valueDependencies);
	}

	public function leaf(Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		return $this->statement($stmt, false, $frame, $state);
	}

	/**
	 * A statement at its end; a split one's calls were read where they were made (called()).
	 */
	private function statement(Stmt $stmt, bool $split, Frame $frame, PathState $state): PathState
	{
		$state = NetteModel::afterStatement($stmt, $state);
		$node = $frame->getNode();
		if ($node instanceof ClassMethod && !$frame->isForeign() && !$frame->isFree()) {
			$this->bodies[spl_object_id($node)] ??= [$node, $frame->getLexicalClass(), $frame->getFile()];
		}

		$memoKey = spl_object_id($stmt) . ($split ? "\0split" : '') . "\0" . $frame->getKey() . "\0"
			. $frame->getCallSite() . "\0" . $state->localsKey($frame->activation());
		/** @phpstan-var list<array<string, mixed>> $effects */
		$effects = $this->memo[$memoKey] ??= self::expanded(
			$this->effects->of($stmt, $frame, $state, $this->readSet, $split),
		);

		return $this->applied($effects, $stmt, $frame, $state);
	}

	public function splitLeaf(Leaf $leaf, Frame $frame, PathState $state): PathState
	{
		return $this->statement($leaf->getStmt(), true, $frame, $state);
	}

	public function called(CallLike $call, Frame $frame, PathState $state): PathState
	{
		if (!$call instanceof MethodCall) {
			return $state;
		}

		$memoKey = spl_object_id($call) . "\0" . $frame->getKey() . "\0" . $frame->getCallSite() . "\0"
			. $state->localsKey($frame->activation());
		/** @phpstan-var list<array<string, mixed>> $effects */
		$effects = $this->memo[$memoKey] ??= self::expanded(
			$this->effects->callEffects($call, $frame, $state, $this->readSet),
		);

		return $this->applied($effects, $call, $frame, $state);
	}

	public function assigned(Expr $assignment, Frame $frame, PathState $state): PathState
	{
		$memoKey = spl_object_id($assignment) . "\0" . $frame->getKey() . "\0" . $frame->getCallSite() . "\0"
			. $state->localsKey($frame->activation());
		/** @phpstan-var list<array<string, mixed>> $effects */
		$effects = $this->memo[$memoKey] ??= self::expanded(
			$this->effects->assignmentEffects($assignment, $frame, $state, $this->readSet),
		);

		return $this->applied($effects, $assignment, $frame, $state);
	}

	/**
	 * @param list<array<string, mixed>> $effects
	 */
	private function applied(array $effects, Node $stmt, Frame $frame, PathState $state): PathState
	{
		if ($effects === []) {
			return $state;
		}

		$domain = $state->getDomain();
		assert($domain instanceof TemplateTraceState);
		$site = ['file' => $frame->getFile(), 'line' => $stmt->getStartLine()];
		$renderSite = self::renderSite($frame, $stmt->getStartLine());
		$fileSite = $frame->getFile() . "\0" . spl_object_id($stmt);
		foreach ($effects as $effect) {
			if (
				array_key_exists('argument', $effect)
				&& ($effect['kind'] === 'setFile' || ($effect['hasFile'] === true && is_string($effect['identity'])
					&& !TemplateEffects::isEngine($effect['identity'])))
			) {
				$argument = $effect['argument'];
				assert($argument instanceof Expr || $argument === null);
				$domain = $this->sited(
					$domain,
					$effect['kind'] === 'setFile' ? MutationFact::KIND_SET_FILE : self::SITE_RENDER,
					$stmt,
					$frame,
					$state,
					null,
					$this->effects->fileTarget($argument, $frame->getFile()),
				);
			}

			if ($effect['kind'] === 'setFile' && $effect['identity'] === TemplateTraceState::CREATED) {
				$state = $state->withVar(self::VAR_FILE_SITE, $fileSite);
			}

			if ($effect['kind'] === 'setFile' && $effect['identity'] === TemplateTraceState::OWN) {
				if (!$frame->isForeign()) {
					$domain = $this->sited(
						$domain,
						self::SITE_OWN_FILE,
						$stmt,
						$frame,
						$state,
						null,
						null,
						false,
						"\0own",
					);
				}

				$path = $effect['path'];
				assert(is_string($path) || $path === null);
				$state = $state
					->withVar(self::VAR_FILE, $path ?? self::FILE_OPAQUE)
					->withVar(self::VAR_FILE_SITE, $fileSite);

				continue;
			}

			if ($effect['kind'] === 'adopt') {
				if ($state->getVar(NetteModel::VAR_PHASE) === Lifecycle::PHASE_EXTERNAL) {
					$this->replacements[$frame->label()] = true;
				}

				$from = [];
				foreach ((array) $effect['from'] as $member) {
					assert(is_string($member));
					$from[] = $member;
				}

				if ($from !== []) {
					[$domain, $state] = $this->adopted($domain, $from, $frame, $state);

					continue;
				}
			}

			if (
				$effect['kind'] === 'assign'
				&& $effect['identity'] === TemplateTraceState::OWN
				&& is_string($effect['name'])
				&& !$frame->isForeign()
			) {
				$domain = $this->sited(
					$domain,
					self::SITE_ASSIGN,
					$stmt,
					$frame,
					$state,
					$effect['name'],
					null,
					false,
					"\0" . $effect['name'],
				);
			}

			$domain = $this->anywhere(
				$this->apply(
					$domain,
					$effect,
					$frame,
					$state,
					$renderSite,
					$effect['kind'] === 'setFile' ? $fileSite : null,
				),
				$effect,
				$frame,
				$site,
			);
		}

		return $state->withDomain($domain);
	}

	/**
	 * The renderer's own template property given template objects the trace follows: the own template is the object
	 * stored from here on, with its registrations, creation and file; locals follow the stored object.
	 *
	 * @param list<string> $from
	 * @return array{TemplateTraceState, PathState}
	 */
	private function adopted(TemplateTraceState $domain, array $from, Frame $frame, PathState $state): array
	{
		$adopted = null;
		foreach ($from as $member) {
			$registry = $domain->registry($member);
			$creation = $registry->getCreations() === [] ? $this->effects->creationOf($member) : null;
			if ($creation !== null) {
				$registry = $registry->withCreation($creation);
			}

			$adopted = $adopted === null ? $registry : $adopted->joinedWith($registry, 'conditionally');
		}

		assert($adopted !== null);
		$domain = $domain->withRegistry(
			TemplateTraceState::OWN,
			$domain->registry(TemplateTraceState::OWN)->orWith($adopted)->withObjectOf($adopted),
		);
		$file = $adopted->getFile();
		$state = $state
			->withVar(self::VAR_FILE, $file === TemplateRegistry::FILE_OPAQUE ? self::FILE_OPAQUE : $file)
			->withVar(self::VAR_FILE_SITE, $adopted->getFileSite());

		$activation = $frame->activation();
		foreach ($state->locals($activation) as $name => $ids) {
			if (strncmp($name, "\0", 1) === 0) {
				continue;
			}

			$rebound = $ids;
			unset($rebound[TemplateTraceState::OWN]);
			if (count($from) === 1 && isset($rebound[$from[0]])) {
				unset($rebound[$from[0]]);
				$rebound[TemplateTraceState::OWN] = true;
			}

			$state = $state->withLocal($activation, $name, $rebound);
		}

		return [$domain, $state];
	}

	/**
	 * An effect on a value that may be one of several template objects is one on each that may not happen: an
	 * assignment is conditional, a registration opens what it registers, a file is unknown.
	 *
	 * @param list<array<string, mixed>> $effects
	 * @return list<array<string, mixed>>
	 */
	private static function expanded(array $effects): array
	{
		$expanded = [];
		foreach ($effects as $effect) {
			$identity = $effect['identity'];
			assert(is_string($identity));
			$members = TemplateEffects::eitherOf($identity);
			if (count($members) === 1) {
				$expanded[] = $effect;

				continue;
			}

			foreach ($members as $member) {
				$each = ['identity' => $member] + $effect;
				if ($effect['kind'] === 'callable') {
					$each = [
						'kind' => 'open',
						'identity' => $member,
						'type' => $effect['type'],
						'reason' => CallableFact::OPEN_STORED,
					];
				} elseif ($effect['kind'] === 'assign') {
					$each['maybe'] = true;
				} elseif ($effect['kind'] === 'setFile') {
					$each['path'] = null;
				}

				$expanded[] = $each;
			}
		}

		return $expanded;
	}

	/**
	 * The own template's file as a path variable, an opaque marker for a file no literal names.
	 *
	 * @return string|null null for the convention template
	 */
	public static function initialFile(TemplateRegistry $creation): ?string
	{
		$file = $creation->getFile();
		if ($file === TemplateRegistry::FILE_OPAQUE) {
			return self::FILE_OPAQUE;
		}

		return $file;
	}

	/**
	 * @return string|false|null
	 */
	private static function ownFile(PathState $state)
	{
		$file = $state->getVar(self::VAR_FILE);

		return $file === self::FILE_OPAQUE ? TemplateRegistry::FILE_OPAQUE : $file;
	}

	/**
	 * @return array{file: string, line: int, class: string|null} the statement rendering a template, with the class
	 *   whose code holds it (null in a function or a script)
	 */
	private static function renderSite(Frame $frame, int $line): array
	{
		return [
			'file' => $frame->getFile(),
			'line' => $line,
			'class' => $frame->isFree() ? null : $frame->getLexicalClass()->getName(),
		];
	}

	/**
	 * @param array<string, mixed> $effect
	 * @param array{file: string, line: int, class: string|null}|null $renderSite
	 */
	private function apply(
		TemplateTraceState $domain,
		array $effect,
		Frame $frame,
		PathState $state,
		?array $renderSite = null,
		?string $fileSite = null
	): TemplateTraceState
	{
		$identity = $effect['identity'];
		assert(is_string($identity));
		$registry = $domain->registry($identity);

		switch ($effect['kind']) {
			case 'init':
				$registry = $effect['fromCreate'] === true ? $domain->getCreation() : TemplateRegistry::empty();
				$creation = $effect['creation'] ?? null;
				if (is_array($creation)) {
					/** @phpstan-var Creation $creation */
					$registry = $registry->withCreation($creation);
				}

				return $domain->withRegistry($identity, $registry);
			case 'adopt':
				return $domain->withRegistry($identity, self::replaced($registry, $frame->label()));
			case 'callable':
				/** @var TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG $type */
				$type = $effect['type'];
				$name = $effect['name'];
				assert(is_string($name));
				foreach ($domain->getObservations() as $observation) {
					if ($observation->getIdentity() === $identity) {
						$observation->registeredAfterwards($type, $name);
					}
				}

				$fact = $effect['fact'];
				assert($fact instanceof CallableFact);

				return $domain->withRegistry($identity, $registry->withCallable($type, $name, $fact));
			case 'assign':
				$name = $effect['name'];
				$type = $effect['type'];
				assert(is_string($name) && $type instanceof Type);

				return $domain->withRegistry(
					$identity,
					self::withAssigned(
						$domain,
						$identity,
						$registry,
						$name,
						$type,
						$effect['part'] === true,
						($effect['maybe'] ?? false) === true ? $frame->label() : null,
						self::write($effect, $frame, $name, $type),
					),
				);
			case 'open':
				/** @var TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG|TemplateRegistry::VARIABLE $type */
				$type = $effect['type'];
				/** @var CallableFact::OPEN_* $reason */
				$reason = $effect['reason'];

				return $domain->withRegistry($identity, $registry->withOpening($type, $reason, $frame->label()));
			case 'setFile':
				$path = $effect['path'];
				assert(is_string($path) || $path === null);

				return $domain->withRegistry(
					$identity,
					$registry->withFile($path ?? TemplateRegistry::FILE_OPAQUE, $fileSite),
				);
			default:
				$path = $effect['path'];
				assert(is_string($path) || $path === null);
				$file = $effect['hasFile'] === true
					? $path
					: ($identity === TemplateTraceState::OWN ? self::ownFile($state) : $registry->getFile());
				$params = $effect['params'];
				if ($params === null) {
					$registry = $registry->withOpening(
						TemplateRegistry::VARIABLE,
						CallableFact::OPEN_PARAMETERS,
						$frame->label(),
					);
				}

				$added = $effect['added'] ?? [];
				assert(is_array($params ?? []) && is_array($added));
				foreach (array_merge($params ?? [], $added) as [$name, $type, $maybe]) {
					$registry = self::withAssigned(
						$domain,
						$identity,
						$registry,
						$name,
						$type,
						false,
						$maybe === true ? $frame->label() : null,
						self::write($effect, $frame, $name, $type),
					);
				}

				$domain = $domain->withRegistry($identity, $registry);

				return $this->observed(
					$domain,
					$identity,
					$state,
					is_string($file) ? $file : null,
					false,
					$effect['hasFile'] === true,
					$renderSite,
					self::through($frame),
				);
		}
	}

	/**
	 * @return list<string>
	 */
	private static function through(Frame $frame): array
	{
		$through = [];
		$current = $frame;
		while ($current !== null) {
			$entering = TemplateEffects::entering($current);
			if ($entering === null) {
				break;
			}

			$through[] = $entering;
			$current = $current->getCaller();
		}

		return $through;
	}

	/**
	 * @param array<string, mixed> $effect
	 * @return array<string, Write> where the code of the frame gives the variable the value
	 */
	private static function write(array $effect, Frame $frame, string $name, Type $type): array
	{
		$how = $effect['how'] ?? null;
		if (!is_string($how)) {
			return [];
		}

		$how = sprintf($how, $name);

		return [
			$how . "\0" . $frame->label() . "\0" . $frame->getFile() => [
				'how' => $how,
				'in' => $frame->label(),
				'file' => $frame->getFile(),
				'type' => $type,
			],
		];
	}

	/**
	 * @param array<string, Write> $writes
	 * @return array<string, Write> the values once an element is written into them
	 */
	private static function withElement(array $writes): array
	{
		foreach ($writes as $key => $write) {
			if ($write['type']->isArray()->yes()) {
				$writes[$key]['type'] = new ArrayType(new MixedType(), new MixedType());
			}
		}

		return $writes;
	}

	/**
	 * The domain with a variable assigned; a write into an element of it, or `??=`, keeps what it held and defines it.
	 *
	 * @param array<string, Write> $write
	 */
	private static function withAssigned(
		TemplateTraceState $domain,
		string $identity,
		TemplateRegistry $registry,
		string $name,
		Type $type,
		bool $part,
		?string $conditionallyIn,
		array $write
	): TemplateRegistry
	{
		foreach ($domain->getObservations() as $observation) {
			if ($observation->getIdentity() === $identity) {
				$observation->assignedAfterwards($name);
			}
		}

		$existing = $registry->getVariables()[$name] ?? null;
		if ($existing !== null && $write === []) {
			$existing['writes'] = self::withElement($existing['writes']);
		}

		if ($existing === null) {
			return $conditionallyIn === null
				? $registry->withVariable($name, $type, $write)
				: $registry->withAssignment($name, [
					'always' => false,
					'type' => $type,
					'reason' => 'conditionally in ' . $conditionallyIn,
					'writes' => $write,
				]);
		}

		if (!$part && $conditionallyIn === null) {
			return $registry->withVariable($name, $type, $write);
		}

		$joined = TypeCombinator::union($existing['type'], $type);
		$writes = TemplateRegistry::joinedWrites($existing['writes'], $write);

		return $conditionallyIn === null || $existing['always']
			? $registry->withVariable($name, $joined, $writes)
			: $registry->withAssignment($name, [
				'always' => false,
				'type' => $joined,
				'reason' => $existing['reason'] ?? 'conditionally in ' . $conditionallyIn,
				'writes' => $writes,
			]);
	}

	/**
	 * The renderer's own template rendered once the request ends: the response of a presenter's sendTemplate().
	 */
	public function sendTemplate(PathState $state): PathState
	{
		$domain = $state->getDomain();
		assert($domain instanceof TemplateTraceState);
		$file = self::ownFile($state);
		// The convention template of an action nothing names is no template the analysis knows.
		if ($file === null && $state->getVar(NetteModel::VAR_SENT) === Lifecycle::UNKNOWN_ACTION) {
			return $state;
		}

		return $state->withDomain(
			$this->observed($domain, TemplateTraceState::OWN, $state, is_string($file) ? $file : null, $file === null),
		);
	}

	/**
	 * @param array{file: string, line: int, class: string|null}|null $renderSite
	 * @param list<string> $through
	 */
	private function observed(
		TemplateTraceState $domain,
		string $identity,
		PathState $state,
		?string $file,
		bool $conventional,
		bool $explicit = false,
		?array $renderSite = null,
		array $through = []
	): TemplateTraceState
	{
		$view = $state->hasVar(NetteModel::VAR_SENT) && $state->getVar(NetteModel::VAR_SENT) !== null
			? $state->getVar(NetteModel::VAR_SENT)
			: $state->getVar(NetteModel::VAR_VIEW);

		$registry = $domain->registry($identity);
		$creation = $registry->getCreations() === [] ? $this->effects->creationOf($identity) : null;
		if ($creation !== null) {
			$registry = $registry->withCreation($creation);
		}

		$unattributed = $this->effects->unattributedIn($identity);
		if ($unattributed !== null) {
			foreach (self::REGISTRY_TYPES as $type) {
				$registry = $registry->withOpening($type, CallableFact::OPEN_UNATTRIBUTED, $unattributed);
			}
		}

		return $domain->withObservation(new TemplateObservation(
			$this->nextObservation++,
			$identity,
			$state->getVar(NetteModel::VAR_ENTRY),
			$view === '' || $view === Lifecycle::UNKNOWN_ACTION ? null : $view,
			$file,
			$conventional,
			$registry,
			$identity !== TemplateTraceState::OWN
				? null
				: ($explicit ? self::FILE_SITE_EXPLICIT : $state->getVar(self::VAR_FILE_SITE)),
			$renderSite,
			$through,
		));
	}

	public function models(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->nette->models($target) || TemplateApi::models($target);
	}

	public function handsOver(CallLike $call, Frame $frame, PathState $state): bool
	{
		return $this->handsOver[spl_object_id($call) . "\0" . $frame->getKey() . "\0" . $frame->getCallSite() . "\0"
			. $state->localsKey($frame->activation())]
			??= $this->effects->handsOver($call, $frame, $state);
	}

	public function value(Expr $expr, Frame $frame, PathState $state, ?string $assignedTo): array
	{
		// A child the path holds is the object its factory returned; one it does not is no object the domain follows.
		$held = [];
		foreach ($this->tree->childValue($expr, $frame, $state, $this) ?? [] as $id => $_) {
			if (!ComponentTree::isChild($id)) {
				$held[$id] = true;
			}
		}

		return $held + $this->effects->value($expr, $frame, $state, $assignedTo);
	}

	public function iterated(Expr $expr, Frame $frame, PathState $state): array
	{
		$held = [];
		foreach ($this->tree->iteratedChildren($expr, $frame, $state, $this) as $id => $_) {
			if (!ComponentTree::isChild($id)) {
				$held[$id] = true;
			}
		}

		return $held;
	}

	public function iteratedItems(Expr $expr, Frame $frame): ?array
	{
		return $this->tree->iteratedItems($expr, $frame);
	}

	public function opaqueCall(OpaqueCall $call, Frame $frame, PathState $state): PathState
	{
		$memoKey = spl_object_id($call->getCall()) . "\0" . $call->getReason() . "\0" . $frame->getKey() . "\0"
			. $frame->getCallSite() . "\0" . $state->localsKey($frame->activation());
		/** @phpstan-var list<array<string, mixed>> $effects */
		$effects = $this->opaque[$memoKey] ??= self::expanded($this->effects->opaqueEffects($call, $frame, $state));
		$handed = [];
		foreach ($call->getHanded() as $expr) {
			$handed += Values::of($expr, $frame, $state, $this);
		}

		$state = ComponentTreeModel::opened($handed, $state);
		if ($effects === []) {
			return $state;
		}

		$domain = $state->getDomain();
		assert($domain instanceof TemplateTraceState);
		$site = ['file' => $frame->getFile(), 'line' => $call->getCall()->getStartLine()];
		foreach ($effects as $effect) {
			$domain = $this->anywhere($this->apply($domain, $effect, $frame, $state), $effect, $frame, $site);
		}

		return $state->withDomain($domain);
	}

	public function escaped(array $ids, Frame $frame, PathState $state): PathState
	{
		$effects = self::expanded($this->effects->escapedEffects($ids, $state));
		$state = ComponentTreeModel::opened($ids, $state);
		if ($effects === []) {
			return $state;
		}

		$domain = $state->getDomain();
		assert($domain instanceof TemplateTraceState);
		$site = ['file' => $frame->getFile(), 'line' => $frame->getNode()->getStartLine()];
		foreach ($effects as $effect) {
			$domain = $this->anywhere($this->apply($domain, $effect, $frame, $state), $effect, $frame, $site);
		}

		return $state->withDomain($domain);
	}

	public function exposed(array $ids, Stmt $stmt, Frame $frame, PathState $state): PathState
	{
		$effects = self::expanded($this->effects->exposedEffects($ids, $stmt, $state));
		$state = ComponentTreeModel::opened($ids, $state);
		if ($effects === []) {
			return $state;
		}

		$domain = $state->getDomain();
		assert($domain instanceof TemplateTraceState);
		$site = ['file' => $frame->getFile(), 'line' => $stmt->getStartLine()];
		foreach ($effects as $effect) {
			$domain = $this->anywhere($this->apply($domain, $effect, $frame, $state), $effect, $frame, $site);
		}

		return $state->withDomain($domain);
	}

	public function callsBack(ReflectionMethod $target, $call, Frame $frame, PathState $state): array
	{
		$calls = $this->tree->callsBack($target, $call, $frame, $state, $this);
		if ($frame->isForeign()) {
			return $calls;
		}

		foreach ($this->nette->callsBack($target, $call) as $callBack) {
			$calls[] = $callBack;
		}

		return $calls;
	}

	public function holdsFields(string $id): bool
	{
		return false;
	}

	/**
	 * What the class registers on any of its template objects, wherever the paths do it: the renderer's registrations
	 * when no render of it is seen.
	 *
	 * @return array<string, list<array{file: string, line: int}>> every site of each registration
	 */
	public function getAnywhereSites(): array
	{
		$sites = [];
		foreach ($this->anywhereSites as $key => $byLine) {
			$sites[$key] = array_values($byLine);
		}

		return $sites;
	}

	public static function anywhereKey(string $type, string $name): string
	{
		return $type . "\0" . $name;
	}

	/**
	 * @return list<array{fileArgPresent: bool, literalPath: string|null, site: array{file: string, line: int}}>
	 */
	public function getRenderSites(): array
	{
		return array_values($this->renderSites);
	}

	/**
	 * @param array<string, mixed> $effect
	 * @param array{file: string, line: int} $site
	 */
	private function anywhere(TemplateTraceState $domain, array $effect, Frame $frame, array $site): TemplateTraceState
	{
		$identity = $effect['identity'];
		assert(is_string($identity));
		if (TemplateEffects::isEngine($identity)) {
			return $domain;
		}

		$registry = $domain->registry(TemplateTraceState::ANYWHERE);
		$siteKey = $site['file'] . "\0" . $site['line'];
		switch ($effect['kind']) {
			case 'callable':
				/** @var TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG $type */
				$type = $effect['type'];
				$name = $effect['name'];
				$fact = $effect['fact'];
				assert(is_string($name) && $fact instanceof CallableFact);
				foreach ($fact->getSites() as $factSite) {
					$this->anywhereSites[self::anywhereKey(
						$type,
						$name,
					)][$factSite['file'] . "\0" . $factSite['line']] = $factSite;
				}

				return $domain->withRegistry(
					TemplateTraceState::ANYWHERE,
					$registry->withCallable($type, $name, $fact),
				);
			case 'assign':
				$name = $effect['name'];
				$type = $effect['type'];
				assert(is_string($name) && $type instanceof Type);
				$this->anywhereSites[self::anywhereKey(TemplateRegistry::VARIABLE, $name)][$siteKey] = $site;

				return $domain->withRegistry(
					TemplateTraceState::ANYWHERE,
					self::withAssigned(
						$domain,
						TemplateTraceState::ANYWHERE,
						$registry,
						$name,
						$type,
						$effect['part'] === true,
						($effect['maybe'] ?? false) === true ? $frame->label() : null,
						self::write($effect, $frame, $name, $type),
					),
				);
			case 'open':
				/** @var TemplateRegistry::FILTER|TemplateRegistry::FUNCTION|TemplateRegistry::TAG|TemplateRegistry::VARIABLE $type */
				$type = $effect['type'];
				/** @var CallableFact::OPEN_* $reason */
				$reason = $effect['reason'];
				$this->anywhereSites[self::anywhereKey(
					'open:' . $type,
					$frame->label() . "\0" . $reason,
				)][$siteKey] = $site;

				return $domain->withRegistry(
					TemplateTraceState::ANYWHERE,
					$registry->withOpening($type, $reason, $frame->label()),
				);
			case 'render':
				$path = $effect['path'];
				assert(is_string($path) || $path === null);
				$this->renderSites[$siteKey] ??= [
					'fileArgPresent' => $effect['hasFile'] === true,
					'literalPath' => is_string($path) && !TemplateFiles::isAlternatives($path) ? $path : null,
					'site' => $site,
				];
				$params = $effect['params'] ?? [];
				$added = $effect['added'] ?? [];
				assert(is_array($params) && is_array($added));
				foreach (array_merge($params, $added) as [$name, $type, $maybe]) {
					$this->anywhereSites[self::anywhereKey(TemplateRegistry::VARIABLE, $name)][$siteKey] = $site;
					$registry = self::withAssigned(
						$domain,
						TemplateTraceState::ANYWHERE,
						$registry,
						$name,
						$type,
						false,
						$maybe === true ? $frame->label() : null,
						self::write($effect, $frame, $name, $type),
					);
				}

				return $domain->withRegistry(TemplateTraceState::ANYWHERE, $registry);
			default:
				return $domain;
		}
	}

	public function receiverClass(Expr $receiver, Frame $frame): ?ClassReflection
	{
		return $this->effects->receiverClass($receiver, $frame, $this->readSet);
	}

	public function eventHandlers($call, ClassReflection $receiver, Frame $frame): ?array
	{
		if (!$call->name instanceof Identifier || !$this->events->isEvent($receiver, $call->name->toString())) {
			return null;
		}

		foreach ($this->events->handlerFiles($receiver, $call->name->toString()) as $file) {
			if (!in_array($file, $this->readSet, true)) {
				$this->readSet[] = $file;
			}
		}

		foreach ($this->events->handlerValues($receiver, $call->name->toString()) as $value) {
			$this->valueDependencies[$value[0] . "\0" . $value[1]] = $value;
		}

		return $this->events->readsEveryHandler($receiver, $call->name->toString())
			? $this->events->handlers($receiver, $call->name->toString())
			: null;
	}

	public function skipsCall(ReflectionMethod $target, Frame $frame): bool
	{
		return $this->createTemplate !== null
			&& strtolower($target->getName()) === 'createtemplate'
			&& $target->getDeclaringClass()->getName() === $this->createTemplate->getDeclaringClass()->getName();
	}

	public function boundaryCall(ReflectionMethod $target, $call, Frame $frame, PathState $state): ?array
	{
		if (ComponentTree::operation($target) !== null) {
			return $this->tree->boundaryCall($target, $call, $frame, $state, $this);
		}

		if ($frame->isForeign()) {
			return null;
		}

		$result = $this->nette->boundaryCall($target, $call, $state);
		$mutation = self::VIEW_MUTATIONS[strtolower($target->getName())] ?? null;
		if ($result !== null && $mutation !== null && $target->getDeclaringClass()->getName() === Presenter::class) {
			$domain = $result[1]->getDomain();
			assert($domain instanceof TemplateTraceState);
			$first = $call->args[0] ?? null;
			$result = [$result[0], $result[1]->withDomain($this->sited(
				$domain,
				$mutation,
				$call,
				$frame,
				$state,
				$first instanceof Arg && $first->value instanceof String_ ? $first->value->value : null,
				null,
			))];
		}

		if (
			$result === null
			&& strtolower($target->getName()) === 'setlayout'
			&& $target->getDeclaringClass()->getName() === Presenter::class
		) {
			$result = $this->layoutSet($call, $frame, $state);
		}

		if ($result === null || $result[0] === Flow::NEXT) {
			return $result;
		}

		$effects = self::expanded($this->effects->boundaryRenders($target, $call, $frame, $state, $this->readSet));
		if ($effects === []) {
			return $result;
		}

		[$bucket, $ended] = $result;
		$domain = $ended->getDomain();
		assert($domain instanceof TemplateTraceState);
		$site = ['file' => $frame->getFile(), 'line' => $call->getStartLine()];
		foreach ($effects as $effect) {
			$domain = $this->anywhere(
				$this->apply($domain, $effect, $frame, $ended, self::renderSite($frame, $call->getStartLine())),
				$effect,
				$frame,
				$site,
			);
		}

		return isset($result[2])
			? [$bucket, $ended->withDomain($domain), $result[2]]
			: [$bucket, $ended->withDomain($domain)];
	}

	public function undeclaredCall(ClassReflection $receiver, $call, Frame $frame, PathState $state): ?array
	{
		return null;
	}

	/**
	 * Presenter::setLayout(): a layout the template's {layout auto} looks for besides the default one; false disables it
	 * and true names no layout file anyone writes, so neither is a site.
	 *
	 * @param MethodCall|NullsafeMethodCall|StaticCall $call
	 * @return array{string, PathState}|null
	 */
	private function layoutSet($call, Frame $frame, PathState $state): ?array
	{
		$first = $call->args[0] ?? null;
		$value = $first instanceof Arg ? $first->value : null;
		if ($value instanceof ConstFetch && in_array($value->name->toLowerString(), ['false', 'true'], true)) {
			return null;
		}

		$domain = $state->getDomain();
		assert($domain instanceof TemplateTraceState);

		return [Flow::NEXT, $state->withDomain($this->sited(
			$domain,
			MutationFact::KIND_SET_LAYOUT,
			$call,
			$frame,
			$state,
			$value instanceof String_ ? $value->value : null,
			null,
		))];
	}

	/**
	 * A view or file mutation the path ran, in its lifecycle step; one in a step too late or too early for the view,
	 * reached through a public method an outside caller may call at any time, is also run from outside.
	 *
	 * @param MutationFact::KIND_*|self::SITE_RENDER|self::SITE_ASSIGN|self::SITE_OWN_FILE $kind
	 * @param array{kind: SetFileFact::KIND_*, path: string|null, conventionMethod: string|null}|null $target
	 */
	private function sited(
		TemplateTraceState $domain,
		string $kind,
		Node $node,
		Frame $frame,
		PathState $state,
		?string $argument,
		?array $target,
		bool $unreachable = false,
		string $discriminator = ''
	): TemplateTraceState
	{
		$id = $frame->getFile() . "\0" . spl_object_id($node) . $discriminator;
		$this->sites[$id] ??= [
			'kind' => $kind,
			'file' => $frame->getFile(),
			'line' => $node->getStartLine(),
			'argument' => $argument,
			'target' => $target,
		];
		$phase = $state->getVar(NetteModel::VAR_PHASE) ?? Lifecycle::PHASE_EXTERNAL;
		if ($unreachable) {
			return $domain->withSite(self::siteKey($id, $phase) . self::UNREACHABLE);
		}

		$domain = $domain->withSite(self::siteKey($id, $phase));
		if (
			in_array($phase, [Lifecycle::PHASE_CONSTRUCT, Lifecycle::PHASE_INJECT, Lifecycle::PHASE_SHUTDOWN], true)
			&& self::callableFromOutside($frame)
		) {
			$domain = $domain->withSite(self::siteKey($id, Lifecycle::PHASE_EXTERNAL));
		}

		return $domain;
	}

	/**
	 * @return list<array{ClassMethod, ClassReflection, string}> the methods of the traced object a path ran, with the
	 *   class whose source holds each and its file
	 */
	public function getBodies(): array
	{
		return array_values($this->bodies);
	}

	/**
	 * @return list<string> the methods storing into the renderer's own template property where they are run from
	 *   outside, at a time nothing proves: any render may come after one
	 */
	public function getReplacements(): array
	{
		$labels = array_keys($this->replacements);
		sort($labels, SORT_STRING);

		return $labels;
	}

	/**
	 * The renderer's template replaced by an object the trace does not follow, in the method of the label.
	 */
	public static function replaced(TemplateRegistry $registry, string $label): TemplateRegistry
	{
		$registry = $registry->loweredAll('before ' . $label . ' replaces the template');
		foreach (self::REGISTRY_TYPES as $type) {
			$registry = $registry->withOpening($type, CallableFact::OPEN_REPLACED, $label);
		}

		return $registry;
	}

	public static function siteKey(string $id, string $phase): string
	{
		return $id . "\0" . $phase;
	}

	/**
	 * @return array<string, array{kind: MutationFact::KIND_*|self::SITE_RENDER|self::SITE_ASSIGN|self::SITE_OWN_FILE, file: string, line: int, argument: string|null, target: array{kind: SetFileFact::KIND_*, path: string|null, conventionMethod: string|null}|null}>
	 */
	public function getSites(): array
	{
		return $this->sites;
	}

	private static function callableFromOutside(Frame $frame): bool
	{
		for ($current = $frame; $current !== null; $current = $current->getCaller()) {
			if ($current->isForeign() || $current->isFree()) {
				continue;
			}

			$native = $current->getEntryClass()->getNativeReflection();
			$name = $current->getMethodName();
			if (!$native->hasMethod($name)) {
				continue;
			}

			$method = $native->getMethod($name);
			if ($method->isPublic() && !$method->isStatic() && !self::isLifecycleMethod($name)) {
				return true;
			}
		}

		return false;
	}

	private static function isLifecycleMethod(string $name): bool
	{
		return in_array(strtolower($name), self::LIFECYCLE_METHODS, true)
			|| preg_match('~^(?:inject|action|render|handle)[A-Z0-9]~', $name) === 1;
	}

	public function mayTerminate(string $methodName): bool
	{
		return $this->nette->mayTerminate($methodName);
	}

	public function terminates(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->nette->terminates($receiver, $target);
	}

	public function condition(Expr $condition, Frame $frame, PathState $state): ?bool
	{
		return $this->nette->condition(
			$condition,
			$state,
			fn (Expr $part): ?bool => $this->effects->condition($part, $frame, $state),
		);
	}

	public function allocation(
		New_ $call,
		ClassReflection $class,
		string $id,
		Frame $frame,
		PathState $state
	): ?PathState
	{
		// a first-party object firing events is followed, so a handler code the trace reads appends to it runs where it
		// fires; so is an object of the traced class a static method of it creates, whose template is the renderer's
		return $this->events->declaresFirstPartyEvents($class) || TemplateEffects::createsTheRenderer($class, $frame)
			? ComponentTreeModel::allocated($class, $id, $state)
			: null;
	}

	public function magicAccessor(ClassReflection $class, string $property, bool $write): ?string
	{
		return $write ? MagicProperties::setter($class, $property) : MagicProperties::getter($class, $property);
	}

	public function beforeCall(CallLike $call, Frame $frame, PathState $state): PathState
	{
		return $state;
	}

	public function replaces(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return false;
	}

	public function mayOverride(ReflectionMethod $target, ClassReflection $receiver, Frame $frame): bool
	{
		return $this->overrides !== null && $this->overrides->mayOverride($target, $receiver, $frame);
	}

	/**
	 * A setFile() or a render with a file argument a running body holds past the point every path left it: the file
	 * stays a candidate of the renderer that no path renders.
	 *
	 * @param list<Stmt> $stmts
	 */
	public function unreachable(array $stmts, Frame $frame, PathState $state): PathState
	{
		$domain = $state->getDomain();
		if (!$domain instanceof TemplateTraceState || $frame->isForeign()) {
			return $state;
		}

		foreach ($stmts as $stmt) {
			foreach (self::expanded($this->effects->of($stmt, $frame, $state, $this->readSet)) as $effect) {
				if (
					!array_key_exists('argument', $effect)
					|| ($effect['kind'] !== 'setFile' && ($effect['hasFile'] !== true || !is_string($effect['identity'])
						|| TemplateEffects::isEngine($effect['identity'])))
				) {
					continue;
				}

				$argument = $effect['argument'];
				assert($argument instanceof Expr || $argument === null);
				$domain = $this->sited(
					$domain,
					$effect['kind'] === 'setFile' ? MutationFact::KIND_SET_FILE : self::SITE_RENDER,
					$stmt,
					$frame,
					$state,
					null,
					$this->effects->fileTarget($argument, $frame->getFile()),
					true,
				);
			}
		}

		return $state->withDomain($domain);
	}

}
