<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use Nette\Application\Attributes\TemplateVariable;
use Nette\Application\UI\Control as UiControl;
use Nette\Application\UI\Presenter as UiPresenter;
use Nette\Application\UI\Template as UiTemplate;
use OriPhpstan\Nette\Latte\Bridge\CallableFact;
use OriPhpstan\Nette\Latte\Bridge\MutationFact;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderContextFact;
use OriPhpstan\Nette\Latte\Bridge\ScriptUnit;
use OriPhpstan\Nette\Latte\Bridge\TemplateClassFact;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Cache\LatteCodeVersion;
use OriPhpstan\Nette\NetteTracing\Lifecycle;
use OriPhpstan\Trace\Support\FileReplacement;
use OriPhpstan\Trace\Support\ForkedRunner;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\ProjectInstalledVersions;
use OriPhpstan\Trace\Support\TestCode;
use OriPhpstan\Trace\Support\TokenFactsStore;
use OriPhpstan\Trace\VendorBoundary;
use PHPStan\BetterReflection\Reflection\Adapter\ReflectionMethod;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ArrayType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use function array_chunk;
use function array_keys;
use function array_map;
use function array_merge;
use function array_shift;
use function array_slice;
use function array_unique;
use function array_values;
use function basename;
use function class_exists;
use function count;
use function file;
use function implode;
use function in_array;
use function ksort;
use function ltrim;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function serialize;
use function sha1;
use function sort;
use function sprintf;
use function strncmp;
use function strrpos;
use function strtolower;
use function substr;
use function ucfirst;
use function usort;
use function version_compare;
use const SORT_STRING;

/**
 * Which typed properties of a first-party template class are assigned on every way it is rendered, judged where every
 * class that may create it is a renderer the trace follows; everything else is left to PHPStan.
 *
 * @phpstan-type Rendered array{list<string>, array{array<string, string|null>, list<string>}|null, list<array{string, Finding}>, array<string, bool>, bool}
 * @phpstan-import-type Answers from TemplatePropertyStore
 * @phpstan-import-type Finding from TemplatePropertyStore
 */
final class TemplatePropertyJudge
{

	public const FORMAT_VERSION = 8;

	/** Before this version, nette/application assigns the factory's variables without catching a TypeError. */
	private const SKIPPING_MISMATCH_SINCE = '3.2.7';

	private const RENDERERS_PER_JOB = 25;

	private const JOBS_PER_WORKER = 4;

	private const ASSIGNED = 'assigned';

	private const MAYBE = 'maybe';

	private const MISSING = 'missing';

	private const UNKNOWN = 'unknown';

	private const MISMATCH = 'mismatch';

	private const ATTACHED = 'attached';

	private const OUTSIDE = 'outside';

	private const NEVER_ATTACHED = 'never';

	public const NOTE_DYNAMIC_CLASS = 'dynamicClass';

	public const NOTE_HANDED_ON = 'handedOn';

	public const NOTE_PER_ACTION = 'perAction';

	private TemplatePropertyStore $store;

	private ReflectionProvider $reflectionProvider;

	private TemplateFactoryDefaultResolver $templateFactoryDefault;

	private OpenQuestions $questions;

	private VendorBoundary $boundary;

	private TokenFactsStore $tokenFacts;

	private FileUsesStore $uses;

	private TestCode $testCode;

	private ?string $applicationVersion;

	private UseClassResolver $useClasses;

	private ?ForkedRunner $runner;

	private FileReplacement $replacement;

	/** @var list<string> */
	private array $files = [];

	/** @var array<string, array{self::ATTACHED|self::OUTSIDE|self::NEVER_ATTACHED|self::UNKNOWN, string|null, list<string>, list<array{string, int, string|null}>}> */
	private array $attachments = [];

	/** @var array<string, list<string>> */
	private array $subclasses = [];

	/** @var array<string, list<string>> */
	private array $mentioning = [];

	/** @var array<string, list<string>> */
	private array $using = [];

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(
		TemplatePropertyStore $store,
		ReflectionProvider $reflectionProvider,
		TemplateFactoryDefaultResolver $templateFactoryDefault,
		OpenQuestions $questions,
		array $firstPartyPaths,
		TokenFactsStore $tokenFacts,
		FileUsesStore $uses,
		TestCode $testCode,
		ProjectInstalledVersions $installedVersions,
		FileReplacement $replacement,
		?ForkedRunner $runner = null
	)
	{
		$this->runner = $runner;
		$this->replacement = $replacement;
		$this->store = $store;
		$this->reflectionProvider = $reflectionProvider;
		$this->templateFactoryDefault = $templateFactoryDefault;
		$this->questions = $questions;
		$this->boundary = VendorBoundary::ofPaths($firstPartyPaths);
		$this->tokenFacts = $tokenFacts;
		$this->uses = $uses;
		$this->testCode = $testCode;
		$this->applicationVersion = $installedVersions->getVersion('nette/application');
		$this->useClasses = new UseClassResolver($reflectionProvider);
	}

	/**
	 * @param array<string, PhpRenderFacts> $renderers
	 * @param list<string> $files
	 */
	public function build(array $renderers, array $files): void
	{
		if (!$this->store->isEnabled()) {
			return;
		}

		ksort($renderers, SORT_STRING);
		sort($files, SORT_STRING);
		$hashes = [];
		foreach ($renderers as $name => $facts) {
			$hashes[$name] = $facts->getCanonicalHash();
		}

		$digests = [];
		foreach ($files as $file) {
			$digests[$file] = [$this->tokenFacts->digestOf($file), $this->testCode->isExcluded($file)];
		}

		$key = sha1(serialize([
			self::FORMAT_VERSION,
			LatteCodeVersion::get(),
			$hashes,
			$digests,
			$this->templateFactoryDefault->resolve(),
			$this->templateFactoryDefault->resolveWiring(),
			$this->templateFactoryDefault->resolveServiceTypes(),
			array_map('sha1', $this->templateFactoryDefault->resolveContainerSources() ?? []),
			$this->applicationVersion,
		]));
		if ($this->store->key() === $key) {
			return;
		}

		$this->questions->computing('template properties');
		$this->files = $files;
		try {
			$this->store->replace($key, $this->answers($renderers));
		} finally {
			$this->files = [];
			$this->uses->release();
			$this->attachments = [];
			$this->subclasses = [];
			$this->mentioning = [];
			$this->using = [];
		}
	}

	/**
	 * @param array<string, PhpRenderFacts> $renderers
	 * @return Answers
	 */
	private function answers(array $renderers): array
	{
		/** @var array<string, array<string, bool>> $renderersOf */
		$renderersOf = [];
		/** @var array<string, true> $blocked */
		$blocked = [];
		/** @var array<string, list<string>> $ownClasses */
		$ownClasses = [];
		/** @var array<string, array{array<string, string|null>, list<string>}|null> $actionClasses */
		$actionClasses = [];
		$findings = [];
		foreach ($this->rendered($renderers) as $name => [$own, $byAction, $notes, $creates, $followed]) {
			$ownClasses[$name] = $own;
			$actionClasses[$name] = $byAction;
			if ($byAction !== null) {
				foreach ($byAction[1] as $conventional) {
					if (!in_array($conventional, $byAction[0], true)) {
						$blocked[$conventional] = true;
					}
				}
			}

			foreach ($notes as [$at, $finding]) {
				$findings[$at][] = $finding;
			}

			foreach ($creates as $templateClass => $isOwn) {
				$renderersOf[$templateClass][$name] = $isOwn;
				if (!$followed) {
					$blocked[$templateClass] = true;
				}
			}
		}

		ksort($renderersOf, SORT_STRING);
		/** @var array<string, array<string, TemplatePropertyStore::INITIALISED|TemplatePropertyStore::REPORTED>> $judged */
		$judged = [];
		/** @var array<string, array<string, true>> $declared */
		$declared = [];
		foreach ($renderersOf as $templateClass => $names) {
			$properties = $this->judgedProperties($templateClass);
			foreach ($properties as $property => $declaring) {
				$declared[$declaring][$property] = true;
			}

			if (isset($blocked[$templateClass])) {
				continue;
			}

			ksort($names, SORT_STRING);
			$judgedRenderers = [];
			foreach ($names as $name => $own) {
				$judgedRenderers[$name] = [$renderers[$name], $own, $ownClasses[$name], $actionClasses[$name]];
			}

			$allowed = $this->allowedFiles($templateClass, $judgedRenderers);
			if ($allowed === null) {
				continue;
			}

			foreach (array_keys($properties) as $property) {
				$verdict = $this->judgeProperty($templateClass, $property, $judgedRenderers, $allowed);
				if ($verdict === null) {
					continue;
				}

				if ($verdict === []) {
					$judged[$templateClass][$property] = TemplatePropertyStore::INITIALISED;

					continue;
				}

				$judged[$templateClass][$property] = TemplatePropertyStore::REPORTED;
				foreach ($verdict as [$at, $finding]) {
					$findings[$at][] = $finding;
				}
			}
		}

		ksort($declared, SORT_STRING);
		$classes = [];
		foreach ($declared as $declaring => $properties) {
			ksort($properties, SORT_STRING);
			foreach (array_keys($properties) as $property) {
				$state = $this->declaredState($declaring, $property, $judged, $renderersOf);
				if ($state !== null) {
					$classes[$declaring][$property] = $state;
				}
			}
		}

		ksort($findings, SORT_STRING);
		foreach ($findings as $at => $list) {
			$findings[$at] = self::deduplicated($list);
		}

		return ['classes' => $classes, 'findings' => $findings];
	}

	/**
	 * What each concrete renderer creates its templates of, reflected in forked workers where there are many.
	 *
	 * @param array<string, PhpRenderFacts> $renderers
	 * @return array<string, Rendered>
	 */
	private function rendered(array $renderers): array
	{
		$jobs = [];
		foreach (array_chunk(array_keys($renderers), self::RENDERERS_PER_JOB) as $index => $names) {
			$jobs['renderers ' . $index] = $names;
		}

		$work = function (string $job) use ($jobs, $renderers): array {
			$rendered = [];
			foreach ($jobs[$job] as $name) {
				$one = $this->renderedBy($name, $renderers[$name]);
				if ($one !== null) {
					$rendered[$name] = $one;
				}
			}

			return $rendered;
		};

		$workers = $this->runner === null
			? 1
			: $this->runner->workersFor(count($jobs), self::JOBS_PER_WORKER);
		$parts = $this->runner === null || $workers < 2
			? array_map($work, array_keys($jobs))
			: array_values($this->runner->run(array_keys($jobs), $work, $workers));

		return array_merge(...$parts);
	}

	/**
	 * @return Rendered|null null for a script and a class that renders only through its subclasses
	 */
	private function renderedBy(string $name, PhpRenderFacts $facts): ?array
	{
		if (ScriptUnit::is($name) || !$this->reflectionProvider->hasClass($name)) {
			return null;
		}

		$renderer = $this->reflectionProvider->getClass($name);
		if ($renderer->isAbstract()) {
			return null;
		}

		[$own, $atSites, $followed, $byAction] = $this->creations($renderer, $facts);
		foreach ($facts->getRenderContexts() as $context) {
			foreach ($context->isOwn() ? [] : $this->createdClasses($context, $own) ?? [] as $created) {
				$atSites[] = $created;
			}
		}

		$creates = [];
		foreach ([[$atSites, false], [$own, true]] as [$classes, $isOwn]) {
			foreach ($classes as $created) {
				$templateClass = $this->firstPartyClass($created);
				if ($templateClass !== null) {
					$creates[$templateClass] = ($creates[$templateClass] ?? false) || $isOwn;
				}
			}
		}

		return [
			$own,
			$byAction,
			$this->notFollowed($renderer, $facts, [...$own, ...$atSites], $byAction),
			$creates,
			$followed,
		];
	}

	/**
	 * The sites of a renderer the judge cannot follow a template object through, which leave a template class to
	 * PHPStan: a creation of no constant class, a template handed on unread, a presenter's per-action template classes.
	 *
	 * @param list<string> $creates
	 * @param array{array<string, string|null>, list<string>}|null $byAction
	 * @return list<array{string, Finding}>
	 */
	private function notFollowed(
		ClassReflection $renderer,
		PhpRenderFacts $facts,
		array $creates,
		?array $byAction
	): array
	{
		$name = $renderer->getName();
		$notes = [];
		foreach ([...$facts->getRenderContexts(), ...$facts->getEndContexts()] as $context) {
			foreach ($context->getCreations() as $creation) {
				if ($creation['kind'] !== RenderContextFact::CREATED_UNKNOWN) {
					continue;
				}

				[$class, $line, $where] = $this->locateSite($renderer, $creation['file'], $creation['line']);
				$notes[] = [$class, self::note(self::NOTE_DYNAMIC_CLASS, $context->getLabel(), $name, $line, $where)];
			}
		}

		$judged = false;
		foreach ($creates as $created) {
			$templateClass = $this->firstPartyClass($created);
			$judged = $judged || ($templateClass !== null && $this->judgedProperties($templateClass) !== []);
		}

		if (!$judged || $facts->getDiscovery() === null) {
			return $notes;
		}

		foreach ($facts->getEndContexts() as $context) {
			$method = null;
			foreach ($context->getOpenings() as $opening) {
				if (in_array(
					$opening['reason'],
					[CallableFact::OPEN_STORED, CallableFact::OPEN_UNREAD_CALL, CallableFact::OPEN_INCLUDE],
					true,
				)) {
					$method = $opening['method'];

					break;
				}
			}

			[$class, $line, $where] = $this->locateMethod($renderer, $method ?? $context->getLabel());
			$notes[] = [$class, self::note(self::NOTE_HANDED_ON, $context->getLabel(), $name, $line, $where)];
		}

		if (
			$byAction === null
			&& $renderer->is(UiPresenter::class)
			&& $this->perActionClasses($renderer, $facts) !== []
		) {
			$notes[] = [$name, self::note(self::NOTE_PER_ACTION, $name, $name, null, null)];
		}

		return $notes;
	}

	/**
	 * @return Finding
	 */
	private static function note(string $reason, string $subject, string $renderer, ?int $line, ?string $tip): array
	{
		return [
			'kind' => TemplatePropertyStore::KIND_NOT_FOLLOWED,
			'template' => $subject,
			'property' => $reason,
			'renderer' => $renderer,
			'line' => $line,
			'certain' => false,
			'path' => '',
			'others' => 0,
			'tip' => $tip,
		];
	}

	/**
	 * A site in the code of the renderer or of an ancestor, else the renderer's class with the site in the tip.
	 *
	 * @return array{string, int|null, string|null}
	 */
	private function locateSite(ClassReflection $renderer, string $file, int $line): array
	{
		foreach ([$renderer, ...$renderer->getParents()] as $member) {
			$located = $this->ownedLine($member->getName(), $file, $line);
			if ($located !== null) {
				return [$located[0], $located[1], null];
			}
		}

		return [$renderer->getName(), null, sprintf('The site is in %s.', $this->nameOf($file))];
	}

	/**
	 * The method a label or an opening names (`Class::method()`), where its class declares it in its own file.
	 *
	 * @return array{string, int|null, string|null}
	 */
	private function locateMethod(ClassReflection $renderer, string $label): array
	{
		if (
			preg_match('~^([^:]+)::(\w+)\(\)$~', $label, $match) === 1
			&& $this->reflectionProvider->hasClass($match[1])
		) {
			$native = $this->reflectionProvider->getClass($match[1])->getNativeReflection();
			if ($native->hasMethod($match[2])) {
				$method = $native->getMethod($match[2]);
				$located = $this->ownedLine(
					$method->getDeclaringClass()->getName(),
					(string) $method->getFileName(),
					(int) $method->getStartLine(),
				);
				if ($located !== null) {
					return [$located[0], $located[1], null];
				}
			}
		}

		return [$renderer->getName(), null, null];
	}

	/**
	 * The answer for a property where its class declares it, which PHPStan asks: every concrete first-party class
	 * extending the declaring class is judged or may be created by nothing; reported when any of them is.
	 *
	 * @param array<string, array<string, TemplatePropertyStore::INITIALISED|TemplatePropertyStore::REPORTED>> $judged
	 * @param array<string, array<string, bool>> $renderersOf
	 * @return TemplatePropertyStore::INITIALISED|TemplatePropertyStore::REPORTED|null null leaves it to PHPStan
	 */
	private function declaredState(
		string $declaring,
		string $property,
		array $judged,
		array $renderersOf
	): ?string
	{
		$state = null;
		foreach ($this->concreteSubclasses($declaring) as $class) {
			if (isset($judged[$class][$property])) {
				$state = $state === TemplatePropertyStore::REPORTED ? $state : $judged[$class][$property];

				continue;
			}

			if (isset($renderersOf[$class]) || $this->allowedFiles($class, []) === null) {
				return null;
			}
		}

		return $state;
	}

	/**
	 * The first-party classes that are the class or extend it and can be instantiated, found through the files naming
	 * each one's short name.
	 *
	 * @return list<string>
	 */
	private function concreteSubclasses(string $class): array
	{
		if (isset($this->subclasses[$class])) {
			return $this->subclasses[$class];
		}

		$found = [$class => true];
		$queue = [$class];
		while ($queue !== []) {
			$parent = array_shift($queue);
			foreach ($this->filesMentioning(self::shortName($parent)) as $file) {
				foreach ($this->tokenFacts->declarationsIn($file) as [$declared]) {
					$child = $this->firstPartyClass($declared);
					if (
						$child === null
						|| isset($found[$child])
						|| $this->reflectionProvider->getClass($child)->getParentClass() === null
						|| $this->reflectionProvider->getClass($child)->getParentClass()->getName() !== $parent
					) {
						continue;
					}

					$found[$child] = true;
					$queue[] = $child;
				}
			}
		}

		$concrete = [];
		foreach (array_keys($found) as $member) {
			$reflection = $this->reflectionProvider->getClass($member);
			if ($reflection->isClass() && !$reflection->isAbstract()) {
				$concrete[] = $member;
			}
		}

		sort($concrete, SORT_STRING);

		return $this->subclasses[$class] = $concrete;
	}

	/**
	 * The class's name as declared when it is a first-party template class.
	 */
	private function firstPartyClass(string $class): ?string
	{
		$lineage = $this->lineage($class);
		if ($lineage === [] || strtolower($lineage[0]) !== strtolower(ltrim($class, '\\'))) {
			return null;
		}

		return $lineage[0];
	}

	/**
	 * One finding per line, template property and kind: renderers sharing a render call (a base class's render()) get
	 * the first renderer's finding, naming the others.
	 *
	 * @param list<Finding> $findings
	 * @return list<Finding>
	 */
	private static function deduplicated(array $findings): array
	{
		/** @var array<string, array{Finding, list<string>}> $byKey */
		$byKey = [];
		foreach ($findings as $finding) {
			$key = serialize([$finding['line'], $finding['template'], $finding['property'], $finding['kind']]);
			if (isset($byKey[$key])) {
				if ($finding['kind'] !== TemplatePropertyStore::KIND_NOT_FOLLOWED) {
					$byKey[$key][1][] = $finding['renderer'];
				}

				continue;
			}

			$byKey[$key] = [$finding, []];
		}

		$deduplicated = [];
		foreach ($byKey as [$finding, $others]) {
			if ($others !== []) {
				$finding['tip'] = self::joinedTip($finding['tip'], sprintf(
					'This render does not get it from %s either.',
					implode(', ', $others),
				));
			}

			$deduplicated[] = $finding;
		}

		usort(
			$deduplicated,
			static fn (array $a, array $b): int => [$a['line'] ?? 0, $a['template'], $a['property'], $a['renderer']]
				<=> [$b['line'] ?? 0, $b['template'], $b['property'], $b['renderer']],
		);

		return $deduplicated;
	}

	/**
	 * The classes a renderer may create its templates of, its own and those it creates at a site, and whether its
	 * render contexts are every way it renders them.
	 *
	 * @return array{list<string>, list<string>, bool, array{array<string, string|null>, list<string>}|null}
	 */
	private function creations(ClassReflection $renderer, PhpRenderFacts $facts): array
	{
		$byAction = null;
		$creates = [];
		$atSites = [];
		$followed = $facts->getDiscovery() !== null;
		$templateClass = $facts->getTemplateClass();
		$candidates = $facts->getTemplateClassCandidates();
		if ($templateClass !== null) {
			$candidates[] = $templateClass;
		}

		$named = false;
		foreach ($candidates as $candidate) {
			$class = $candidate->getClassName();
			if ($class === TemplateClassFact::DYNAMIC_CLASS_NAME) {
				$followed = false;

				continue;
			}

			$channel = $candidate->getChannel();
			if (in_array(
				$channel,
				[TemplateClassFact::CHANNEL_FACTORY_DEFAULT, TemplateClassFact::CHANNEL_TEMPLATE_FLOOR],
				true,
			)) {
				continue;
			}

			if (in_array(
				$channel,
				[TemplateClassFact::CHANNEL_CREATE_TEMPLATE, TemplateClassFact::CHANNEL_FACTORY_STATIC],
				true,
			)) {
				$atSites[] = $class;
			} else {
				$creates[] = $class;
				$named = true;
			}
		}

		$default = $this->templateFactoryDefault->resolve();
		if (!$named && $default !== null) {
			$creates[] = $default;
		}

		$presenter = $renderer->is(UiPresenter::class);
		if ($presenter) {
			$creates[] = (string) preg_replace('#Presenter$#', '', $renderer->getName()) . 'Template';
			$perAction = $this->perActionClasses($renderer, $facts);
			$byAction = $perAction === [] ? null : $this->actionClasses($renderer, $facts);
			foreach ($perAction as $class) {
				$creates[] = $class;
				$followed = $followed && $byAction !== null;
			}

			if (!$facts->isLifecycleTraced()) {
				$followed = false;
			}
		} elseif ($renderer->is(UiControl::class)) {
			$creates[] = (string) preg_replace('#Control$#', '', $renderer->getName()) . 'Template';
		}

		if ($facts->getEndContexts() !== [] || !self::rendersTemplates($facts)) {
			$followed = false;
		}

		return [$creates, $atSites, $followed, $byAction];
	}

	/**
	 * The per-action template classes of a presenter (`<Base><Action>Template` where it exists, else `<Base>Template`)
	 * of the actions its requests enter by and of the views, which hold every action changeAction() sets.
	 *
	 * @return list<string>
	 */
	private function perActionClasses(ClassReflection $presenter, PhpRenderFacts $facts): array
	{
		$base = (string) preg_replace('#Presenter$#', '', $presenter->getName());
		$names = [];
		foreach ($facts->getViews() as $view) {
			$names[] = $view->getName();
		}

		foreach ($facts->getRenderContexts() as $context) {
			if ($context->isOwn() && $context->getAction() !== null) {
				$names[] = $context->getAction();
			}
		}

		$classes = [];
		foreach (array_unique($names) as $name) {
			$class = $base . ucfirst($name) . 'Template';
			if ($this->isTemplateClass($class)) {
				$classes[] = $class;
			}
		}

		return $classes;
	}

	/**
	 * The class Presenter::formatTemplateClass() gives the template of each action the presenter's requests enter by
	 * (null for the factory's own), where the action in effect wherever the template is created is the entry action.
	 *
	 * @return array{array<string, string|null>, list<string>}|null null where that is not provable
	 */
	private function actionClasses(ClassReflection $presenter, PhpRenderFacts $facts): ?array
	{
		foreach ($facts->getMutations() as $mutation) {
			if (in_array($mutation->getKind(), [MutationFact::KIND_SET_ACTION, MutationFact::KIND_SWITCH], true)) {
				return null;
			}
		}

		$native = $presenter->getNativeReflection();
		foreach (['formatTemplateClass', 'checkTemplateClass'] as $method) {
			$file = $native->getMethod($method)->getFileName();
			if ($file !== false && $this->boundary->isFirstParty($file)) {
				return null;
			}
		}

		foreach ($native->getMethods() as $method) {
			$name = strtolower($method->getName());
			$file = $method->getFileName();
			if (
				($name === '__construct' || strncmp($name, 'inject', 6) === 0)
				&& $file !== false
				&& $this->boundary->isFirstParty($file)
				&& preg_match('~template|flashmessage~i', self::sourceOf($method)) === 1
			) {
				return null;
			}
		}

		foreach (['changeaction', 'switch'] as $name) {
			foreach ($this->filesMentioning($name) as $file) {
				if ($this->usesOf($file)->changesAction()) {
					return null;
				}
			}
		}

		$base = (string) preg_replace('#Presenter$#', '', $presenter->getName());
		$conventional = [];
		foreach ([$base . 'Template', ...$this->perActionClasses($presenter, $facts)] as $class) {
			$firstParty = $this->firstPartyClass($class);
			if ($firstParty !== null) {
				$conventional[] = $firstParty;
			}
		}

		$byAction = [];
		foreach ($facts->getRenderContexts() as $context) {
			if (!$context->isOwn()) {
				continue;
			}

			$action = $context->getAction();
			if ($action === null || $action === Lifecycle::UNKNOWN_ACTION) {
				return null;
			}

			$class = $base . ucfirst($action) . 'Template';
			$byAction[$action] = $this->isTemplateClass($class)
				? $this->firstPartyClass($class) ?? $class
				: ($this->isTemplateClass($base . 'Template') ? $this->firstPartyClass(
					$base . 'Template',
				) ?? $base . 'Template' : null);
		}

		return [$byAction, $conventional];
	}

	private static function rendersTemplates(PhpRenderFacts $facts): bool
	{
		foreach ($facts->getRenderContexts() as $context) {
			if (!$context->isEngine()) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The classes the template object a context renders may be, by its creation: the class it names, else the
	 * factory's own class or the renderer's own template classes.
	 *
	 * @param list<string> $own
	 * @return list<string>|null null where a creation names no class the trace knows, or the trace did not see the
	 *   object created
	 */
	private function createdClasses(RenderContextFact $context, array $own): ?array
	{
		$creations = $context->getCreations();
		if ($creations === []) {
			return null;
		}

		$classes = [];
		foreach ($creations as $creation) {
			if ($creation['kind'] === RenderContextFact::CREATED_UNKNOWN) {
				return null;
			}

			if ($creation['class'] !== null) {
				$classes[] = $creation['class'];
			} elseif ($creation['kind'] === RenderContextFact::CREATED_BY_CONTROL) {
				foreach ($own as $class) {
					$classes[] = $class;
				}
			} else {
				$default = $this->templateFactoryDefault->resolve();
				if ($default !== null) {
					$classes[] = $default;
				}
			}
		}

		return array_values(array_unique($classes));
	}

	/**
	 * Whether a render context may render an object of the template class: an own context for an own class (a
	 * presenter's convention class only of its action), another one where its creation may create the class.
	 *
	 * @param list<string> $ownClasses
	 * @param array{array<string, string|null>, list<string>}|null $byAction
	 */
	private function rendersClass(
		RenderContextFact $context,
		string $templateClass,
		bool $own,
		array $ownClasses,
		?array $byAction
	): bool
	{
		if ($context->isEngine()) {
			return false;
		}

		if ($context->isOwn()) {
			if ($own && $byAction !== null && in_array($templateClass, $byAction[1], true)) {
				$created = $byAction[0][(string) $context->getAction()] ?? null;

				return $created !== null && $this->firstPartyClass($created) === $templateClass;
			}

			return $own;
		}

		$created = $this->createdClasses($context, $ownClasses);
		if ($created === null) {
			return true;
		}

		foreach ($created as $class) {
			if ($this->firstPartyClass($class) === $templateClass) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The first-party template classes an object of the class is: the class and its ancestors.
	 *
	 * @return list<string>
	 */
	private function lineage(string $class): array
	{
		if (!$this->isTemplateClass($class)) {
			return [];
		}

		$lineage = [];
		$reflection = $this->reflectionProvider->getClass($class);
		foreach ([$reflection, ...$reflection->getParents()] as $member) {
			$file = $member->getFileName();
			if ($file !== null && $this->boundary->isFirstParty($file)) {
				$lineage[] = $member->getName();
			}
		}

		return $lineage;
	}

	private function isTemplateClass(string $class): bool
	{
		if (!$this->reflectionProvider->hasClass($class)) {
			return false;
		}

		$reflection = $this->reflectionProvider->getClass($class);

		return $reflection->isClass() && $reflection->is(UiTemplate::class);
	}

	/**
	 * The files that may name the template class: its own and its subclasses', and the files the traces of its
	 * renderers read; a file only reading or writing its properties, or uncounted test code, is no obstacle.
	 *
	 * @param array<string, array{PhpRenderFacts, bool, list<string>, array{array<string, string|null>, list<string>}|null}> $renderers
	 * @return array<string, true>|null null where another first-party file may create the template, render it or hand
	 *   it on
	 */
	private function allowedFiles(string $templateClass, array $renderers): ?array
	{
		$allowed = [];
		foreach ($renderers as [$facts]) {
			foreach ($facts->getReadSet() as $file) {
				$allowed[$file] = true;
			}
		}

		foreach ($this->lineage($templateClass) as $class) {
			foreach ($this->filesUsing($class) as $file) {
				if (!isset($allowed[$file]) && $this->mayCreateOrHandOn($this->usesOf($file), $class)) {
					return null;
				}
			}
		}

		return $allowed;
	}

	/**
	 * The files mentioning the class that declare neither it nor a subclass and are not uncounted test code.
	 *
	 * @return list<string>
	 */
	private function filesUsing(string $class): array
	{
		if (isset($this->using[$class])) {
			return $this->using[$class];
		}

		$using = [];
		foreach ($this->filesMentioning(self::shortName($class)) as $file) {
			if (!$this->testCode->isExcluded($file) && !$this->declaresSubclass($file, $class)) {
				$using[] = $file;
			}
		}

		return $this->using[$class] = $using;
	}

	private function declaresSubclass(string $file, string $class): bool
	{
		foreach ($this->tokenFacts->declarationsIn($file) as [$declared]) {
			if (
				$this->reflectionProvider->hasClass($declared)
				&& $this->reflectionProvider->getClass($declared)->is($class)
			) {
				return true;
			}
		}

		return false;
	}

	private function mayCreateOrHandOn(FileUses $uses, string $class): bool
	{
		$class = strtolower($class);
		if (!$uses->names($class)) {
			return true;
		}

		foreach ($uses->creations() as $creation) {
			if ($creation['class'] === $class) {
				return true;
			}
		}

		foreach ($uses->returnTypes() as $returned) {
			if ($returned['class'] === $class && !$returned['private']) {
				return true;
			}
		}

		foreach ($uses->uses() as $use) {
			if (
				in_array($use['kind'], ['call', 'attach', 'other'], true)
				&& in_array($class, $this->useClasses->resolved($use['classes']), true)
			) {
				return true;
			}
		}

		return false;
	}

	private function usesOf(string $file): FileUses
	{
		return $this->uses->of($file) ?? FileUses::of([]);
	}

	/**
	 * The properties PHPStan reports as uninitialized unless something assigns them, declared by the class or a
	 * first-party ancestor and written by no constructor the class runs.
	 *
	 * @return array<string, string> property => declaring class
	 */
	private function judgedProperties(string $templateClass): array
	{
		$effective = $this->reflectionProvider->getClass($templateClass)->getNativeReflection()->getConstructor();
		$effectiveSource = $effective === null || !in_array(
			$effective->getDeclaringClass()->getName(),
			$this->lineage($templateClass),
			true,
		)
			? ''
			: self::sourceOf($effective);

		$properties = [];
		foreach ($this->lineage($templateClass) as $declaring) {
			$native = $this->reflectionProvider->getClass($declaring)->getNativeReflection();
			$constructor = $native->getConstructor();
			$constructorSource = $effectiveSource;
			if ($constructor !== null && $constructor->getDeclaringClass()->getName() === $declaring) {
				$constructorSource .= self::sourceOf($constructor);
			}

			foreach ($native->getProperties() as $property) {
				$name = $property->getName();
				if (
					isset($properties[$name])
					|| $property->getDeclaringClass()->getName() !== $declaring
					|| $property->isStatic()
					|| !$property->hasType()
					|| $property->hasDefaultValue()
					|| $property->isPromoted()
					|| $property->isReadOnly()
					|| preg_match('~\$this\s*->\s*' . preg_quote($name, '~') . '\b~', $constructorSource) === 1
				) {
					continue;
				}

				$properties[$name] = $declaring;
			}
		}

		ksort($properties, SORT_STRING);

		return $properties;
	}

	private static function sourceOf(ReflectionMethod $method): string
	{
		$file = $method->getFileName();
		$start = $method->getStartLine();
		$end = $method->getEndLine();
		$lines = $file === false || $start === false || $end === false ? false : @file($file);

		return $lines === false ? '' : implode('', array_slice($lines, $start - 1, $end - $start + 1));
	}

	/**
	 * @param array<string, array{PhpRenderFacts, bool, list<string>, array{array<string, string|null>, list<string>}|null}> $renderers
	 * @param array<string, true> $allowed
	 * @return list<array{string, Finding}>|null null leaves the property to PHPStan, empty says it is initialised,
	 *   otherwise the findings at each render call whose renders or template factory do not all assign it
	 */
	private function judgeProperty(
		string $templateClass,
		string $property,
		array $renderers,
		array $allowed
	): ?array
	{
		$findings = [];
		$outside = null;
		foreach ($renderers as $renderer => [$facts, $own, $ownClasses, $byAction]) {
			$judged = $this->judgeRenderer(
				$templateClass,
				$property,
				$renderer,
				[$facts, $own, $ownClasses, $byAction],
				$allowed,
				$outside,
				false,
			);
			if ($judged === null) {
				return null;
			}

			foreach ($judged as $finding) {
				$findings[] = $finding;
			}

			$unattached = $this->unattachedRenders(
				$templateClass,
				$property,
				$renderer,
				[$facts, $own, $ownClasses, $byAction],
				$allowed,
				$outside,
			);
			foreach ($unattached as $finding) {
				$findings[] = $finding;
			}
		}

		return $findings;
	}

	/**
	 * The renders of a `new` object of a control another object of which some path attaches: certain at the site when,
	 * judged with no `$presenter` from the template factory, every render path of the control misses the property.
	 *
	 * @param array{PhpRenderFacts, bool, list<string>, array{array<string, string|null>, list<string>}|null} $judged
	 * @param array<string, true> $allowed
	 * @param string|false|null $outside
	 * @return list<array{string, Finding}>
	 */
	private function unattachedRenders(
		string $templateClass,
		string $property,
		string $renderer,
		array $judged,
		array $allowed,
		&$outside
	): array
	{
		$reflection = $this->reflectionProvider->getClass($renderer);
		if ($property !== 'presenter' || $reflection->is(UiPresenter::class) || !$reflection->is(UiControl::class)) {
			return [];
		}

		[$attachment, , , $sites] = $this->attachment($renderer);
		if ($attachment !== self::OUTSIDE || $sites === []) {
			return [];
		}

		$missing = $this->judgeRenderer(
			$templateClass,
			$property,
			$renderer,
			$judged,
			$allowed,
			$outside,
			true,
		);
		if ($missing === null || $missing === []) {
			return [];
		}

		foreach ($missing as [, $finding]) {
			if ($finding['kind'] !== TemplatePropertyStore::KIND_UNINITIALIZED || !$finding['certain']) {
				return [];
			}
		}

		$findings = [];
		foreach ($sites as [$file, $line, $class]) {
			$location = $class === null ? null : $this->ownedLine($class, $file, $line);
			// Renders in one file reported at the class are one finding.
			$findings[$location === null ? $file : $file . "\0" . $line] = [$location[0] ?? $renderer, [
				'kind' => TemplatePropertyStore::KIND_UNATTACHED_RENDER,
				'template' => $templateClass,
				'property' => $property,
				'renderer' => $renderer,
				'line' => $location[1] ?? null,
				'certain' => true,
				'path' => '',
				'others' => 0,
				'tip' => sprintf(
					'%s renders a new %s no path attaches before the render, and the template factory assigns $presenter'
					. ' only to a control attached to a presenter.',
					$this->nameOf($file),
					$renderer,
				),
			]];
		}

		return array_values($findings);
	}

	/**
	 * @param array{PhpRenderFacts, bool, list<string>, array{array<string, string|null>, list<string>}|null} $judged
	 * @param array<string, true> $allowed
	 * @param string|false|null $outside
	 * @return list<array{string, Finding}>|null
	 */
	private function judgeRenderer(
		string $templateClass,
		string $property,
		string $renderer,
		array $judged,
		array $allowed,
		&$outside,
		bool $unattached
	): ?array
	{
		[$facts, $own, $ownClasses, $byAction] = $judged;
		$findings = [];
		/** @var array<string, array{location: array{string, int|null, string|null}, failing: list<string>, tip: string|null, created: string|null}> $locations */
		$locations = [];
		$touched = false;
		$mismatch = null;
		foreach ($facts->getRenderContexts() as $context) {
			if (!$this->rendersClass($context, $templateClass, $own, $ownClasses, $byAction)) {
				continue;
			}

			[$state, $reason] = $this->stateOf(
				$templateClass,
				$property,
				$renderer,
				$facts,
				$context,
				$ownClasses,
				$unattached,
			);
			if ($state === self::ASSIGNED) {
				$touched = true;

				continue;
			}

			if ($state === self::MISMATCH) {
				$mismatch = [self::joinedTip($reason, $this->createdAt($context)), $this->locate(
					$renderer,
					$context,
				)];

				break;
			}

			if (
				$state === self::UNKNOWN
				|| (!$context->isOwn() && $this->createdClasses($context, $ownClasses) === null)
			) {
				return null;
			}

			$location = $this->locate($renderer, $context);
			$key = $location[0] . "\0" . ($location[1] ?? 0);
			$locations[$key] ??= [
				'location' => $location,
				'failing' => [],
				'tip' => null,
				'created' => $this->createdAt($context),
			];
			if ($state === self::MAYBE) {
				$touched = true;
			}

			if ($reason !== null) {
				$locations[$key]['tip'] ??= $reason;
			}

			$locations[$key]['failing'][] = $context->getLabel();
		}

		if ($mismatch !== null) {
			[$tip, [$class, $line, $where]] = $mismatch;
			$findings[] = [$class, [
				'kind' => TemplatePropertyStore::KIND_TYPE_ERROR,
				'template' => $templateClass,
				'property' => $property,
				'renderer' => $renderer,
				'line' => $line,
				'certain' => true,
				'path' => '',
				'others' => 0,
				'tip' => self::joinedTip($tip, $where),
			]];

			return $findings;
		}

		$certain = !$touched;
		$outsideTip = null;
		if ($certain && $locations !== []) {
			$outside ??= $this->writtenOutside($templateClass, $property, $allowed) ?? false;
			if ($outside !== false) {
				$certain = false;
				$outsideTip = sprintf(
					'%s, outside the render paths, may write $%s on a template.',
					$outside,
					$property,
				);
			}
		}

		ksort($locations, SORT_STRING);
		foreach ($locations as ['location' => [$class, $line, $where], 'failing' => $failing, 'tip' => $tip, 'created' => $created]) {
			sort($failing, SORT_STRING);
			$failing = array_values(array_unique($failing));
			$findings[] = [$class, [
				'kind' => TemplatePropertyStore::KIND_UNINITIALIZED,
				'template' => $templateClass,
				'property' => $property,
				'renderer' => $renderer,
				'line' => $line,
				'certain' => $certain,
				'path' => $failing[0],
				'others' => count($failing) - 1,
				'tip' => self::joinedTip(self::joinedTip($outsideTip ?? $tip, $created), $where),
			]];
		}

		return $findings;
	}

	/**
	 * Where the template object a context renders is created, for a template created at a site.
	 */
	private function createdAt(RenderContextFact $context): ?string
	{
		if ($context->isOwn()) {
			return null;
		}

		$sites = [];
		foreach ($context->getCreations() as $creation) {
			$sites[] = $this->nameOf($creation['file']);
		}

		$sites = array_values(array_unique($sites));
		sort($sites, SORT_STRING);

		return $sites === [] ? null : sprintf('The template is created in %s.', implode(', ', $sites));
	}

	private static function joinedTip(?string $tip, ?string $where): ?string
	{
		if ($where === null) {
			return $tip;
		}

		return $tip === null ? $where : $tip . ' ' . $where;
	}

	/**
	 * Where the contract of a render is called: the render statement in a first-party class; for a presenter its
	 * render<View>() method, else its action<View>() method; otherwise the renderer's class, with the reason.
	 *
	 * @return array{string, int|null, string|null} the class, the line (null for the class's own line) and the reason
	 */
	private function locate(string $renderer, RenderContextFact $context): array
	{
		$reflection = $this->reflectionProvider->getClass($renderer);
		if ($context->isOwn() && $reflection->is(UiPresenter::class)) {
			$view = $context->getView();
			if ($view === null) {
				return [$renderer, null, null];
			}

			$native = $reflection->getNativeReflection();
			foreach (['render', 'action'] as $prefix) {
				$name = $prefix . ucfirst($view);
				if (!$native->hasMethod($name)) {
					continue;
				}

				$method = $native->getMethod($name);
				$located = $this->ownedLine(
					$method->getDeclaringClass()->getName(),
					(string) $method->getFileName(),
					(int) $method->getStartLine(),
				);
				if ($located !== null) {
					return [$located[0], $located[1], null];
				}
			}

			$action = $context->getAction();
			if ($action !== null && $action !== $view && $native->hasMethod('action' . ucfirst($action))) {
				$method = $native->getMethod('action' . ucfirst($action));
				$located = $this->ownedLine(
					$method->getDeclaringClass()->getName(),
					(string) $method->getFileName(),
					(int) $method->getStartLine(),
				);
				if ($located !== null) {
					return [$located[0], $located[1], sprintf(
						'No render%1$s() or action%1$s() method of %2$s in its own code handles the view, so this is'
						. ' reported at action%3$s(), which the request enters by.',
						ucfirst($view),
						$renderer,
						ucfirst($action),
					)];
				}
			}

			return [$renderer, null, sprintf(
				'No render%1$s() or action%1$s() method of %2$s in its own code handles the view, so this is reported'
				. ' at the class.',
				ucfirst($view),
				$renderer,
			)];
		}

		$site = $context->getSite();
		$located = $site === null || $site['class'] === null
			? null
			: $this->ownedLine($site['class'], $site['file'], $site['line']);
		if ($located !== null) {
			return [$located[0], $located[1], null];
		}

		if ($site === null) {
			return [$renderer, null, sprintf(
				'%s renders the template where the analysis sees no render call, so this is reported at the class.',
				$context->getLabel(),
			)];
		}

		return [$renderer, null, sprintf(
			'%s renders the template in %s, code of no class of its own, so this is reported at the class.',
			$context->getLabel(),
			$this->nameOf($site['file']),
		)];
	}

	/**
	 * A line in the code of a first-party class (not a trait it uses), reported where the class is analysed.
	 *
	 * @return array{string, int}|null
	 */
	private function ownedLine(string $class, string $file, int $line): ?array
	{
		if (!$this->reflectionProvider->hasClass($class)) {
			return null;
		}

		$reflection = $this->reflectionProvider->getClass($class);
		if (
			$reflection->isTrait()
			|| $reflection->isAnonymous()
			|| $reflection->getFileName() !== $file
			|| !$this->boundary->isFirstParty($file)
		) {
			return null;
		}

		return [$reflection->getName(), $line];
	}

	/**
	 * @param list<string> $ownClasses
	 * @return array{self::*, string|null}
	 */
	private function stateOf(
		string $templateClass,
		string $property,
		string $renderer,
		PhpRenderFacts $facts,
		RenderContextFact $context,
		array $ownClasses,
		bool $unattached
	): array
	{
		$factory = $this->contextFactoryAssigns(
			$templateClass,
			$property,
			$renderer,
			$facts,
			$context,
			$ownClasses,
			$unattached,
		);
		if ($factory !== null && $factory[0] === self::MISMATCH) {
			if ($this->assignsUnconditionally()) {
				return $factory;
			}

			$factory = null;
		}

		$assignment = $context->getVariables()[$property] ?? null;
		if ($assignment !== null && $assignment['always']) {
			return [self::ASSIGNED, null];
		}

		if ($factory !== null && $factory[0] !== self::MAYBE && $factory[0] !== self::MISSING) {
			return $factory;
		}

		if ($assignment !== null) {
			return [self::MAYBE, $assignment['reason'] === null ? $factory[1] ?? null : sprintf(
				'It is assigned %s.',
				$assignment['reason'],
			)];
		}

		foreach ($context->getOpenings() as $opening) {
			if ($opening['type'] === 'variable') {
				return [self::MAYBE, sprintf(
					'%s assigns template variables the trace cannot name.',
					$opening['method'],
				)];
			}
		}

		return $factory ?? [self::MISSING, null];
	}

	private function assignsUnconditionally(): bool
	{
		return $this->applicationVersion !== null
			&& version_compare($this->applicationVersion, self::SKIPPING_MISMATCH_SINCE, '<');
	}

	/**
	 * What the template factory writes for the template object a context renders, by its creation: as for the own
	 * template, by the control given to the factory, or nothing for `new`; creations that disagree leave it unknown.
	 *
	 * @param list<string> $ownClasses
	 * @return array{self::ASSIGNED|self::UNKNOWN|self::MAYBE|self::MISSING|self::MISMATCH, string|null}|null
	 */
	private function contextFactoryAssigns(
		string $templateClass,
		string $property,
		string $renderer,
		PhpRenderFacts $facts,
		RenderContextFact $context,
		array $ownClasses,
		bool $unattached
	): ?array
	{
		if ($context->isOwn() || $this->createdClasses($context, $ownClasses) === null) {
			return $context->isOwn() || self::createsOthersThroughTheFactory($facts)
				? $this->factoryAssigns(
					$templateClass,
					$property,
					$renderer,
					$facts->getCreateTemplateControl(),
					$context->isOwn(),
					false,
					$unattached,
				)
				: null;
		}

		$answers = [];
		foreach ($context->getCreations() as $creation) {
			if ($creation['kind'] === RenderContextFact::CREATED_BY_NEW) {
				$answers[serialize(null)] = null;
			} elseif ($creation['kind'] === RenderContextFact::CREATED_BY_CONTROL) {
				$answer = $this->factoryAssigns(
					$templateClass,
					$property,
					$renderer,
					$facts->getCreateTemplateControl(),
					false,
					false,
					$unattached,
				);
				$answers[serialize($answer)] = $answer;
			} else {
				$answer = $this->factoryAssigns(
					$templateClass,
					$property,
					$renderer,
					$creation['control'],
					false,
					true,
				);
				$answers[serialize($answer)] = $answer;
			}
		}

		return count($answers) === 1 ? array_values($answers)[0] : [self::UNKNOWN, null];
	}

	/**
	 * Whether the templates a renderer creates besides its own come from the template factory: none from a static
	 * create().
	 */
	private static function createsOthersThroughTheFactory(PhpRenderFacts $facts): bool
	{
		foreach ($facts->getTemplateClassCandidates() as $candidate) {
			if ($candidate->getChannel() === TemplateClassFact::CHANNEL_FACTORY_STATIC) {
				return false;
			}
		}

		return true;
	}

	/**
	 * What the template factory writes into a template it creates for the renderer (each non-null value of a declared
	 * property, a rejected one throwing before SKIPPING_MISMATCH_SINCE), and the `#[TemplateVariable]` properties.
	 *
	 * @param PhpRenderFacts::CONTROL_*|string|null $control
	 * @return array{self::ASSIGNED|self::UNKNOWN|self::MAYBE|self::MISSING|self::MISMATCH, string|null}|null the state
	 *   with the mismatched value or the reason; null where it writes nothing
	 */
	private function factoryAssigns(
		string $templateClass,
		string $property,
		string $renderer,
		?string $control,
		bool $sent,
		bool $atSite = false,
		bool $unattached = false
	): ?array
	{
		$rendererReflection = $this->reflectionProvider->getClass($renderer);
		$presenter = $rendererReflection->is(UiPresenter::class);
		if (
			$sent
			&& $presenter
			&& class_exists(TemplateVariable::class)
			&& $rendererReflection->hasNativeProperty($property)
			&& $rendererReflection->getNativeReflection()->getProperty($property)->getAttributes(
				TemplateVariable::class,
			) !== []
		) {
			return [self::ASSIGNED, null];
		}

		if (
			!in_array($control, [PhpRenderFacts::CONTROL_SELF, PhpRenderFacts::CONTROL_NONE], true)
			&& !($atSite && $control === PhpRenderFacts::CONTROL_OTHER)
		) {
			return null;
		}

		if ($control === PhpRenderFacts::CONTROL_OTHER && in_array($property, ['control', 'presenter'], true)) {
			return [self::UNKNOWN, null];
		}

		$type = $this->reflectionProvider->getClass($templateClass)->getNativeProperty($property)->getNativeType();
		switch ($property) {
			case 'flashes':
				return self::fits($type, new ArrayType(new MixedType(), new MixedType()), $templateClass, $property);
			case 'control':
				return $control === PhpRenderFacts::CONTROL_SELF
					? self::fits($type, new ObjectType($renderer), $templateClass, $property)
					: null;
			case 'presenter':
				if ($control !== PhpRenderFacts::CONTROL_SELF) {
					return null;
				}

				if ($presenter) {
					return self::fits($type, new ObjectType($renderer), $templateClass, $property);
				}

				if ($unattached) {
					return [self::MISSING, null];
				}

				[$attachment, $site, $roots] = $this->attachment($renderer);
				if ($attachment === self::OUTSIDE || $attachment === self::NEVER_ATTACHED) {
					return [$attachment === self::OUTSIDE ? self::MAYBE : self::MISSING, sprintf(
						'%s renders %s outside a presenter, where the template factory assigns no $presenter.',
						$site,
						$renderer,
					)];
				}

				if ($attachment === self::UNKNOWN) {
					return [self::UNKNOWN, null];
				}

				$value = [];
				foreach ($roots as $root) {
					$value[] = new ObjectType($root);
				}

				return self::fits($type, TypeCombinator::union(...$value), $templateClass, $property);
			case 'user':
			case 'baseUrl':
			case 'basePath':
				$wiring = $this->templateFactoryDefault->resolveWiring();
				if ($wiring === null) {
					return [self::UNKNOWN, null];
				}

				$wired = $wiring[$property === 'user' ? TemplateFactoryDefaultResolver::KEY_USER : TemplateFactoryDefaultResolver::KEY_HTTP_REQUEST] ?? null;
				if ($wired === null) {
					return null;
				}

				return self::fits(
					$type,
					$property === 'user' ? new ObjectType($wired) : new StringType(),
					$templateClass,
					$property,
				);
			default:
				return null;
		}
	}

	/**
	 * @return array{self::ASSIGNED|self::UNKNOWN|self::MISMATCH, string|null}
	 */
	private static function fits(Type $type, Type $value, string $templateClass, string $property): array
	{
		$accepts = $type->isSuperTypeOf($value);
		if ($accepts->yes()) {
			return [self::ASSIGNED, null];
		}

		if ($accepts->maybe()) {
			return [self::UNKNOWN, null];
		}

		return [self::MISMATCH, sprintf(
			'The template factory assigns %s to %s::$%s of type %s.',
			$value->describe(VerbosityLevel::typeOnly()),
			$templateClass,
			$property,
			$type->describe(VerbosityLevel::typeOnly()),
		)];
	}

	/**
	 * Whether the control is attached to a presenter whenever it renders: every first-party creation of it is a
	 * component factory or an addComponent(), and no first-party file renders or hands on an object of it otherwise.
	 *
	 * @return array{self::ATTACHED|self::OUTSIDE|self::NEVER_ATTACHED|self::UNKNOWN, string|null, list<string>, list<array{string, int, string|null}>}
	 */
	private function attachment(string $control): array
	{
		if (isset($this->attachments[$control])) {
			return $this->attachments[$control];
		}

		$this->attachments[$control] = [self::UNKNOWN, null, [], []];
		$lower = strtolower($control);
		$creators = [];
		$unknown = false;
		$outside = [];
		$fresh = [];
		$possibly = false;
		$queue = [self::shortName($control)];
		$seen = [];
		while ($queue !== []) {
			$name = array_shift($queue);
			if (isset($seen[$name])) {
				continue;
			}

			$seen[$name] = true;
			foreach ($this->filesMentioning($name) as $file) {
				if (
					$this->testCode->isExcluded($file)
					|| $this->declaresSubclass($file, $control)
					&& $name === self::shortName($control)
				) {
					continue;
				}

				$uses = $this->usesOf($file);
				$factories = [];
				foreach ($uses->returnTypes() as $returned) {
					if ($returned['class'] !== $lower || self::isComponentFactory($returned['method'])) {
						continue;
					}

					if ($returned['inClass'] === null) {
						$unknown = true;

						continue;
					}

					$factories[strtolower($returned['inClass']) . '::' . strtolower($returned['method'])] = true;
					$queue[] = self::shortName($returned['inClass']);
				}

				foreach ($uses->creations() as $creation) {
					if (
						$creation['class'] === $lower
						&& $creation['kind'] !== 'new'
						&& !self::isComponentFactory($creation['method'] ?? '')
						&& !isset($factories[strtolower((string) $creation['inClass']) . '::' . strtolower(
							(string) $creation['method'],
						)])
					) {
						$unknown = true;
					}
				}

				foreach ($uses->uses() as $use) {
					if (
						$use['kind'] !== 'attach'
						|| !in_array($lower, $this->useClasses->resolved($use['classes']), true)
					) {
						continue;
					}

					foreach ($this->useClasses->resolved($use['receivers']) as $receiver) {
						if ($receiver === FileUses::UNKNOWN || $receiver === FileUses::TEMPLATE) {
							$unknown = true;
						} else {
							$creators[$receiver] = true;
						}
					}
				}

				foreach ($uses->uses() as $use) {
					if (
						$use['kind'] === 'attach'
						|| !in_array($lower, $this->useClasses->resolved($use['classes']), true)
					) {
						continue;
					}

					$method = $use['method'] ?? '';
					if ($use['kind'] === 'call' && strncmp((string) $use['member'], 'render', 6) === 0) {
						if (
							$use['flow'] === AttachmentFlow::ATTACHED
							|| $this->rendersAnother($use['fresh'], $control)
						) {
							continue;
						}

						$outside[] = $this->nameOf($file);
						if ($use['fresh'] === $lower) {
							$fresh[] = [$file, $use['line'], $use['class']];
						} else {
							$possibly = true;
						}
					} elseif (
						$use['kind'] === 'return'
						&& self::isComponentFactory($method)
						&& $use['class'] !== null
					) {
						$creators[$use['class']] = true;
					} elseif (
						$use['kind'] === 'other'
						|| $use['kind'] === 'return'
						&& !isset($factories[strtolower((string) $use['class']) . '::' . strtolower($method)])
					) {
						$unknown = true;
					}
				}
			}
		}

		if ($outside !== []) {
			sort($outside, SORT_STRING);
			sort($fresh);
			$fresh = $this->passesItself($control) ? [] : $fresh;
			$never = !$possibly && !$unknown && $creators === [] && $fresh !== [] && !$this->registered($control);

			return $this->attachments[$control] = [
				$never ? self::NEVER_ATTACHED : self::OUTSIDE,
				$outside[0],
				[],
				$fresh,
			];
		}

		if ($unknown || $creators === []) {
			return $this->attachments[$control] = [self::UNKNOWN, null, [], []];
		}

		ksort($creators, SORT_STRING);
		$roots = [];
		foreach (array_keys($creators) as $creator) {
			if (!$this->reflectionProvider->hasClass($creator)) {
				return $this->attachments[$control] = [self::UNKNOWN, null, [], []];
			}

			$reflection = $this->reflectionProvider->getClass($creator);
			if ($reflection->is(UiPresenter::class)) {
				$roots[] = $reflection->getName();

				continue;
			}

			if (!$reflection->is(UiControl::class)) {
				return $this->attachments[$control] = [self::UNKNOWN, null, [], []];
			}

			[$state, $site, $parentRoots] = $this->attachment($reflection->getName());
			if ($state !== self::ATTACHED) {
				return $this->attachments[$control] = [
					$state === self::NEVER_ATTACHED ? self::OUTSIDE : $state,
					$site,
					[],
					[],
				];
			}

			foreach ($parentRoots as $root) {
				$roots[] = $root;
			}
		}

		return $this->attachments[$control] = [self::ATTACHED, null, $roots, []];
	}

	/**
	 * Whether the container may give an object of the control: its code names the class, or a service, or what its
	 * create() or get() returns, is of a class related to it or of none; without the container any may.
	 */
	private function registered(string $control): bool
	{
		$types = $this->templateFactoryDefault->resolveServiceTypes();
		$sources = $this->templateFactoryDefault->resolveContainerSources();
		if ($types === null || $sources === null) {
			return true;
		}

		$named = '~(?<![\w\\\\])\\\\?' . preg_quote($control, '~') . '(?![\w\\\\])~i';
		foreach ($sources as $source) {
			if (preg_match($named, $source) === 1) {
				return true;
			}
		}

		foreach ($types as $type) {
			if ($type === null || $this->related($type, $control)) {
				return true;
			}

			$service = $this->reflectionProvider->getClass($type);
			foreach (['create', 'get'] as $method) {
				if (!$service->hasNativeMethod($method)) {
					continue;
				}

				$returned = $service->getNativeMethod($method)->getVariants()[0]->getReturnType();
				$classes = $returned->getObjectClassNames();
				if ($classes === [] && !$returned->isObject()->no()) {
					return true;
				}

				foreach ($classes as $class) {
					if ($this->related($class, $control)) {
						return true;
					}
				}
			}
		}

		return false;
	}

	private function related(string $type, string $control): bool
	{
		if (!$this->reflectionProvider->hasClass($type)) {
			return true;
		}

		$reflection = $this->reflectionProvider->getClass($type);

		return $reflection->is($control) || $this->reflectionProvider->getClass($control)->is($reflection->getName());
	}

	/**
	 * Whether the render is of a `new` object of a class that is not the control or a subclass of it.
	 */
	private function rendersAnother(?string $fresh, string $control): bool
	{
		return $fresh !== null
			&& $fresh !== strtolower($control)
			&& $this->reflectionProvider->hasClass($fresh)
			&& !$this->reflectionProvider->getClass($fresh)->is($control);
	}

	/**
	 * Whether the control's own code, or a first-party ancestor's or trait's, hands `$this` on, so an object of it may
	 * attach itself.
	 */
	private function passesItself(string $control): bool
	{
		$reflection = $this->reflectionProvider->getClass($control);
		foreach ([$reflection, ...$reflection->getParents()] as $class) {
			foreach ([$class, ...array_values($class->getTraits(true))] as $member) {
				$file = $member->getFileName();
				if (
					$file !== null
					&& $this->boundary->isFirstParty($file)
					&& $this->usesOf($file)->passesItself($member->getName())
				) {
					return true;
				}
			}
		}

		return false;
	}

	private static function isComponentFactory(string $method): bool
	{
		return strncmp(strtolower($method), 'createcomponent', 15) === 0;
	}

	/**
	 * @return list<string>
	 */
	private function filesMentioning(string $lowercaseName): array
	{
		if (isset($this->mentioning[$lowercaseName])) {
			return $this->mentioning[$lowercaseName];
		}

		$mentioning = [];
		foreach ($this->files as $file) {
			if ($this->tokenFacts->mentions($file, $lowercaseName)) {
				$mentioning[] = $file;
			}
		}

		return $this->mentioning[$lowercaseName] = $mentioning;
	}

	/**
	 * The first site outside the render paths that may write the property onto an object of the template class: on a
	 * value of the class or a supertype, a template the trace knows, or a value of unknown class where such may be.
	 *
	 * @param array<string, true> $allowed
	 */
	private function writtenOutside(string $templateClass, string $property, array $allowed): ?string
	{
		$types = [FileUses::TEMPLATE => true];
		foreach ($this->reflectionProvider->getClass($templateClass)->getAncestors() as $ancestor) {
			$types[strtolower($ancestor->getName())] = true;
		}

		$sites = [];
		foreach ($this->filesMentioning(strtolower($property)) as $file) {
			if (isset($allowed[$file]) || $this->testCode->isExcluded($file)) {
				continue;
			}

			$uses = $this->usesOf($file);
			$named = $this->tokenFacts->mentions($file, 'oncreate');
			foreach (array_keys($types) as $type) {
				$named = $named || $uses->namesInType($type);
			}

			foreach ($uses->uses() as $use) {
				if ($use['kind'] !== 'write' || $use['member'] !== $property) {
					continue;
				}

				foreach ($this->useClasses->resolved($use['classes']) as $class) {
					if (isset($types[$class]) || $class === FileUses::UNKNOWN && $named) {
						$sites[] = $this->replacement->toProject($file);

						break;
					}
				}
			}
		}

		if ($sites === []) {
			return null;
		}

		sort($sites, SORT_STRING);

		return basename($sites[0]);
	}

	private function nameOf(string $file): string
	{
		return basename($this->replacement->toProject($file));
	}

	private static function shortName(string $class): string
	{
		$separator = strrpos($class, '\\');

		return strtolower($separator === false ? $class : substr($class, $separator + 1));
	}

}
