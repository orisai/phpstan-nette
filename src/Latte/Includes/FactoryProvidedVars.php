<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Includes;

use LogicException;
use Nette\Application\Attributes\TemplateVariable;
use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Nette\Application\UI\Template as UiTemplate;
use Nette\Bridges\ApplicationLatte\DefaultTemplate;
use Nette\Bridges\ApplicationLatte\Template as BridgeTemplate;
use Nette\Http\IRequest;
use Nette\Security\User;
use OriPhpstan\Nette\Component\Shape\Certainty;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryRecordSource;
use OriPhpstan\Nette\Latte\Bridge\Discovery\DiscoveryStore;
use OriPhpstan\Nette\Latte\Bridge\Pairing\PairingJudge;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\Qualification;
use OriPhpstan\Nette\Latte\Bridge\RenderContextFact;
use OriPhpstan\Nette\Latte\Bridge\RenderContextSelection;
use OriPhpstan\Nette\Latte\Bridge\ScriptUnit;
use OriPhpstan\Nette\Latte\Bridge\TemplateClassFact;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Declarations\CommonClassAncestor;
use OriPhpstan\Nette\Latte\Declarations\PropertyTypeResolver;
use OriPhpstan\Nette\Latte\Declarations\TemplateClassProperties;
use OriPhpstan\Nette\Latte\Declarations\TypeDescriptionUnion;
use OriPhpstan\Trace\Support\RuntimeClasses;
use PHPStan\DependencyInjection\Container;
use PHPStan\PhpDoc\TypeStringResolver;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use function array_key_exists;
use function array_keys;
use function class_exists;
use function implode;
use function in_array;
use function is_a;
use function ksort;
use function ltrim;
use function method_exists;
use function preg_replace;
use function serialize;
use function sha1;
use function sort;
use function sprintf;
use function strpos;
use function strtolower;
use function ucfirst;
use const SORT_STRING;

/**
 * The variables Nette's TemplateFactory writes onto a template before rendering, resolved per template from the
 * renderers linked to it and read off the installed resolved template class.
 */
final class FactoryProvidedVars
{

	public const RECORD_SOURCE_SERVICE_NAME = 'latteDiscoveryRecordSource';

	public const PAIRING_JUDGE_SERVICE_NAME = 'lattePairingJudge';

	private const VAR_CONTROL = 'control';

	private const VAR_PRESENTER = 'presenter';

	public const VARIABLES = ['user', 'baseUrl', 'basePath', 'flashes', self::VAR_CONTROL, self::VAR_PRESENTER];

	/**
	 * The keys the `createTemplate()` control argument decides; every other key is a wired dependency's.
	 */
	private const FROM_CONTROL_ARGUMENT = [self::VAR_CONTROL, self::VAR_PRESENTER];

	/**
	 * The keys naming the renderer itself, of which each way reaching a template has an object of its own class.
	 */
	public const RENDERER_IDENTITY_VARIABLES = [self::VAR_CONTROL, self::VAR_PRESENTER];

	/**
	 * The keys whose factory-side value is never null without asking a container (`$flashes` falls back to `[]`).
	 */
	private const NEVER_NULL_FROM_FACTORY = ['flashes'];

	/**
	 * The factory's non-object values, for the type clause of the write.
	 */
	private const WRITTEN_VALUE_TYPES = ['baseUrl' => 'string', 'basePath' => 'string', 'flashes' => 'array'];

	/**
	 * The keys whose value is a wired TemplateFactory dependency or derived from one, with whether the value is the
	 * dependency itself.
	 */
	private const FROM_DEPENDENCY = [
		'user' => [TemplateFactoryDefaultResolver::KEY_USER, true],
		'baseUrl' => [TemplateFactoryDefaultResolver::KEY_HTTP_REQUEST, false],
		'basePath' => [TemplateFactoryDefaultResolver::KEY_HTTP_REQUEST, false],
	];

	private const DEPENDENCY_CLASSES = [
		TemplateFactoryDefaultResolver::KEY_USER => User::class,
		TemplateFactoryDefaultResolver::KEY_HTTP_REQUEST => IRequest::class,
	];

	private Container $container;

	private ?TypeDescriptionUnion $typeUnion = null;

	private DiscoveryStore $store;

	private TemplateFactoryDefaultResolver $templateFactoryDefault;

	private bool $enabled;

	private ?DiscoveryRecordSource $recordSource = null;

	private ?PairingJudge $judge = null;

	/** @var array<string, array{vars: array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>, classes: list<string>, renderers: array<string, list<string>>, factoryRenderers: list<string>}> */
	private array $memo = [];

	/**
	 * Keyed by template class and renderer, as the control-argument keys differ per renderer.
	 *
	 * @var array<string, array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>>
	 */
	private array $byRenderer = [];

	/** @var array<string, array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>> */
	private array $templateVariables = [];

	/** @var array<string, array{string, array<string, string>|null}|null> */
	private array $declared = [];

	public function __construct(
		Container $container,
		DiscoveryStore $store,
		TemplateFactoryDefaultResolver $templateFactoryDefault,
		bool $enabled
	)
	{
		$this->container = $container;
		$this->store = $store;
		$this->templateFactoryDefault = $templateFactoryDefault;
		$this->enabled = $enabled;
	}

	/**
	 * @return array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>
	 */
	public function resolveFor(string $projectRelativePath): array
	{
		return $this->resolved($projectRelativePath)['vars'];
	}

	/**
	 * The variable types for the scope; a possibly written untyped property is nullable, as its implicit null is
	 * exported.
	 *
	 * @return array<string, string>
	 */
	public function typesFor(string $projectRelativePath): array
	{
		$types = [];
		foreach ($this->resolveFor($projectRelativePath) as $name => $entry) {
			$types[$name] = $entry['certainty'] === Certainty::HAPPENS || isset($entry['typed'])
				? $entry['type']
				: $this->nullable($entry['type']);
		}

		return $types;
	}

	/**
	 * @return array<string, string> factory variable a way reaching the template without the factory leaves possibly
	 *   undefined => the reason
	 */
	public function maybeFor(string $projectRelativePath): array
	{
		$maybe = [];
		foreach ($this->resolveFor($projectRelativePath) as $name => $entry) {
			if (isset($entry['maybe'])) {
				$maybe[$name] = $entry['maybe'];
			}
		}

		return $maybe;
	}

	/**
	 * @return array<string, string>
	 */
	public function provenanceFor(string $projectRelativePath): array
	{
		$provenance = [];
		foreach ($this->resolveFor($projectRelativePath) as $name => $entry) {
			$provenance[$name] = 'factory:' . $entry['class'];
		}

		return $provenance;
	}

	/**
	 * The template classes this file's scope is derived from, which the template depends on.
	 *
	 * @return list<string>
	 */
	public function templateClassesFor(string $projectRelativePath): array
	{
		return $this->resolved($projectRelativePath)['classes'];
	}

	/**
	 * The renderers whose object a factory variable naming the renderer (`control`, `presenter`) certainly is.
	 *
	 * @return list<string>
	 */
	public function rendererClassesFor(string $projectRelativePath, string $name): array
	{
		return $this->resolved($projectRelativePath)['renderers'][$name] ?? [];
	}

	/**
	 * The renderers rendering the template through Nette's template factory, whatever variables its class declares.
	 *
	 * @return list<string>
	 */
	public function factoryRendererClassesFor(string $projectRelativePath): array
	{
		return $this->resolved($projectRelativePath)['factoryRenderers'];
	}

	/**
	 * The control the renderer creates its template for.
	 *
	 * @return PhpRenderFacts::CONTROL_*|null null where not known
	 */
	public function templateControlOf(string $rendererClass): ?string
	{
		return $this->recordSource()->factsFor($rendererClass)->getCreateTemplateControl();
	}

	/**
	 * @return array{vars: array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>, classes: list<string>, renderers: array<string, list<string>>, factoryRenderers: list<string>}
	 */
	private function resolved(string $projectRelativePath): array
	{
		if (array_key_exists($projectRelativePath, $this->memo)) {
			return $this->memo[$projectRelativePath];
		}

		return $this->memo[$projectRelativePath] = $this->resolve($projectRelativePath);
	}

	/**
	 * @return array{vars: array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>, classes: list<string>, renderers: array<string, list<string>>, factoryRenderers: list<string>}
	 */
	private function resolve(string $projectRelativePath): array
	{
		$nothing = ['vars' => [], 'classes' => [], 'renderers' => [], 'factoryRenderers' => []];

		if (!$this->enabled) {
			return $nothing;
		}

		$classNames = [];
		$engineWays = [];
		foreach ($this->store->recordsForTemplate($projectRelativePath) as $record) {
			$ways = $this->waysOf($record['class'], $record['kind'], $record['view'], $projectRelativePath);
			foreach ($ways['engine'] as $key => $context) {
				$engineWays[$key] = $context;
			}

			if ($ways['factory']) {
				$classNames[$record['class']] = true;
			}
		}

		if ($classNames === []) {
			return $nothing;
		}

		$names = array_keys($classNames);
		sort($names, SORT_STRING);

		$templateClasses = [];
		$renderers = [];
		$rendererClasses = [];
		foreach ($names as $className) {
			$templateClass = $this->templateClassFor($className);
			if ($templateClass === null) {
				$renderers[] = [$className, null, []];

				continue;
			}

			$templateClasses[$templateClass] = true;
			$templateVariables = $this->templateVariablesOf($className);
			foreach ($templateVariables as $entry) {
				$templateClasses[$entry['class']] = true;
			}

			$vars = $this->contractOf(
				$className,
				$this->varsOfRenderer($templateClass, $className),
			) + $templateVariables;
			$renderers[] = [$className, $templateClass, $vars];
			foreach (self::FROM_CONTROL_ARGUMENT as $name) {
				if (($vars[$name]['certainty'] ?? null) === Certainty::HAPPENS) {
					$rendererClasses[$name][] = $className;
				}
			}
		}

		$resolved = self::joinedRenderers($renderers);

		// Kept even when the intersection is empty: a property added to one of them must reanalyse the template.
		$classes = array_keys($templateClasses);
		sort($classes, SORT_STRING);
		ksort($engineWays, SORT_STRING);

		return [
			'vars' => $this->joinedWithEngineWays($resolved, $engineWays),
			'classes' => $classes,
			'renderers' => $rendererClasses,
			'factoryRenderers' => $names,
		];
	}

	/**
	 * The ways a renderer reaches the template: its renders through an engine of its own, which carry none of the
	 * factory's variables, and whether any other way reaches it.
	 *
	 * @return array{engine: array<string, RenderContextFact>, factory: bool}
	 */
	private function waysOf(string $className, string $kind, ?string $view, string $template): array
	{
		$facts = $this->recordSource()->factsFor($className);
		if (RenderContextSelection::rendersNoView($facts, $kind, $view, $template)) {
			return ['engine' => [], 'factory' => false];
		}

		$contexts = $facts->getRenderContexts();
		if ($contexts === [] || RenderContextSelection::isUnrendered($facts, $kind, $view, $template)) {
			return ['engine' => [], 'factory' => true];
		}

		$reaching = RenderContextSelection::reaching($facts, $kind, $view, $template);
		$engine = [];
		$factory = false;
		foreach ($reaching === [] ? $contexts : $reaching as $context) {
			if ($context->isEngine()) {
				$engine[$className . "\0" . $context->getLabel() . "\0" . sha1(
					serialize($context->toArray()),
				)] = $context;
			} else {
				$factory = true;
			}
		}

		return ['engine' => $engine, 'factory' => $factory];
	}

	/**
	 * The factory variables joined over the engine ways: one an engine way does not pass is possibly undefined, one it
	 * passes in an array it does not spell out is `mixed`.
	 *
	 * @param array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}> $vars
	 * @param array<string, RenderContextFact> $engineWays
	 * @return array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>
	 */
	private function joinedWithEngineWays(array $vars, array $engineWays): array
	{
		if ($engineWays === []) {
			return $vars;
		}

		foreach ($vars as $name => $entry) {
			$types = [$entry['type'] => true];
			$maybe = null;
			foreach ($engineWays as $context) {
				$assignment = $context->getVariables()[$name] ?? null;
				if ($assignment !== null) {
					$types[$assignment['type']] = true;
					if (!$assignment['always']) {
						$maybe ??= sprintf(
							'%s assigns it only %s',
							$context->getLabel(),
							RenderContextSelection::reasonFor(
								$context->getLabel(),
								$assignment['reason'] ?? 'conditionally',
							),
						);
					}

					continue;
				}

				if (self::opensVariables($context)) {
					$types['mixed'] = true;
					$maybe ??= sprintf(
						'%s renders this template through a Latte\\Engine with variables it does not spell out',
						$context->getLabel(),
					);

					continue;
				}

				$maybe ??= sprintf(
					'%s renders this template through a Latte\\Engine without it, and no template factory sets it up there',
					$context->getLabel(),
				);
			}

			$entry['type'] = isset($types['mixed']) ? 'mixed' : $this->typeUnion()->ofKeys($types);
			if ($maybe !== null) {
				$entry['maybe'] = $maybe;
			}

			$vars[$name] = $entry;
		}

		return $vars;
	}

	private static function opensVariables(RenderContextFact $context): bool
	{
		foreach ($context->getOpenings() as $opening) {
			if ($opening['type'] === 'variable') {
				return true;
			}
		}

		return false;
	}

	/**
	 * The factory variables with every one the renderer's typed template class declares trusted with the declared
	 * type; what the factory certainly writes keeps its own, narrower type.
	 *
	 * @param array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}> $vars
	 * @return array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>
	 */
	private function contractOf(string $rendererClass, array $vars): array
	{
		$declared = $this->declaredVariablesOf($rendererClass);
		if (
			$declared === null
			|| $declared[1] === null
			|| (
				!$this->declaresVariables($rendererClass)
				&& in_array($declared[0], [DefaultTemplate::class, BridgeTemplate::class], true)
			)
		) {
			return $vars;
		}

		foreach (self::VARIABLES as $name) {
			if (!isset($declared[1][$name]) || ($vars[$name]['certainty'] ?? null) === Certainty::HAPPENS) {
				continue;
			}

			$vars[$name] = ['certainty' => Certainty::HAPPENS, 'type' => $declared[1][$name], 'class' => $declared[0]];
		}

		return $vars;
	}

	/**
	 * Whether the renderer's template class is the project's own, not Nette's DefaultTemplate or the bridge's Template,
	 * which take any variable.
	 */
	public function declaresVariables(string $rendererClass): bool
	{
		$facts = $this->recordSource()->factsFor($rendererClass);
		if (!Qualification::qualifies($facts)) {
			return false; // @codeCoverageIgnore the one caller asks only after templateClassFor() qualified the facts
		}

		$verdict = $this->judge()->judge($facts);

		return $verdict->getOpaques() === []
			&& $verdict->getPrimaryChannel() !== TemplateClassFact::CHANNEL_TEMPLATE_FLOOR
			&& $verdict->getPrimaryClass() !== TemplateClassFact::DYNAMIC_CLASS_NAME
			&& !in_array($verdict->getPrimaryClass(), [DefaultTemplate::class, BridgeTemplate::class], true);
	}

	/**
	 * The renderer's template class and every public property it declares with its type, as `{templateType}` gives them.
	 *
	 * @return array{string, array<string, string>|null}|null the variables are null where the class is not known; null
	 *   where the renderer has no template class whose properties may be read
	 */
	public function declaredVariablesOf(string $rendererClass): ?array
	{
		if (array_key_exists($rendererClass, $this->declared)) {
			return $this->declared[$rendererClass];
		}

		$templateClass = $this->templateClassFor($rendererClass);
		if ($templateClass === null) {
			return $this->declared[$rendererClass] = null;
		}

		return $this->declared[$rendererClass] = [
			$templateClass,
			$this->container->getByType(TemplateClassProperties::class)->of($templateClass),
		];
	}

	private function templateClassFor(string $rendererClassName): ?string
	{
		$facts = $this->recordSource()->factsFor($rendererClassName);

		// judge() throws on non-qualifying facts.
		if (!Qualification::qualifies($facts)) {
			return null;
		}

		$verdict = $this->judge()->judge($facts);

		// The two clauses overlap today, so only the pair is covered by a test: removing one alone changes nothing.
		if (
			$verdict->getOpaques() !== []
			|| $verdict->getPrimaryClass() === TemplateClassFact::DYNAMIC_CLASS_NAME
		) {
			return null;
		}

		$created = $this->createdClassOf($rendererClassName, $facts);

		// The ladder's fallback rungs, the factory's default and the bare interface floor, answer "nobody named a
		// class": the class Nette creates.
		if (in_array(
			$verdict->getPrimaryChannel(),
			[TemplateClassFact::CHANNEL_FACTORY_DEFAULT, TemplateClassFact::CHANNEL_TEMPLATE_FLOOR],
			true,
		)) {
			return $created;
		}

		$primary = $verdict->getPrimaryClass();

		// A `$template` declaration wider than the class Nette creates is satisfied by it; the created class is read.
		return $created !== $primary && RuntimeClasses::isA($created, $primary)
			? $created
			: $primary;
	}

	/**
	 * The class Nette creates the renderer's template of where no first-party channel names one: `<Name>Template`
	 * where it exists, else the factory's own class (DefaultTemplate where no template factory is read).
	 */
	private function createdClassOf(string $rendererClass, PhpRenderFacts $facts): string
	{
		$configured = $this->templateFactoryDefault->resolve() ?? DefaultTemplate::class;
		if (ScriptUnit::is($rendererClass) || !RuntimeClasses::isA($rendererClass, Control::class)) {
			return $configured;
		}

		foreach (['formatTemplateClass', 'checkTemplateClass'] as $hook) {
			if (!in_array(
				(new ReflectionMethod($rendererClass, $hook))->getDeclaringClass()->getName(),
				[Control::class, Presenter::class],
				true,
			)) {
				return $configured;
			}
		}

		$presenter = is_a($rendererClass, Presenter::class, true);
		$base = (string) preg_replace($presenter ? '#Presenter$#' : '#Control$#', '', $rendererClass);
		if ($presenter) {
			$actions = [];
			foreach ($facts->getViews() as $view) {
				$actions[] = $view->getName();
			}

			foreach ($facts->getRenderContexts() as $context) {
				if ($context->isOwn() && $context->getAction() !== null) {
					$actions[] = $context->getAction();
				}
			}

			foreach ($actions as $action) {
				if (self::isTemplateClass($base . ucfirst($action) . 'Template')) {
					return $configured;
				}
			}
		}

		return self::isTemplateClass($base . 'Template') ? $base . 'Template' : $configured;
	}

	private static function isTemplateClass(string $class): bool
	{
		return RuntimeClasses::isClass($class) && is_a($class, UiTemplate::class, true);
	}

	/**
	 * @return array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>
	 */
	private function varsOfRenderer(string $templateClass, string $rendererClass): array
	{
		$key = $templateClass . '|' . $rendererClass;
		if (array_key_exists($key, $this->byRenderer)) {
			return $this->byRenderer[$key];
		}

		return $this->byRenderer[$key] = $this->readTemplateClass($templateClass, $rendererClass);
	}

	/**
	 * @return array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>
	 */
	private function readTemplateClass(string $templateClass, string $rendererClass): array
	{
		// Read as DeclaredVarsResolver reads it, so this and `{templateType}` resolve a property's `@var` alike.
		if (!RuntimeClasses::isClass($templateClass)) {
			return [];
		}

		try {
			$properties = PropertyTypeResolver::resolveAllPublic($templateClass);
		} catch (ReflectionException $e) { // @codeCoverageIgnoreStart the class exists, checked above
			return [];
		} // @codeCoverageIgnoreEnd

		$defaults = (new ReflectionClass($templateClass))->getDefaultProperties();

		$vars = [];
		foreach (self::VARIABLES as $name) {
			if (!array_key_exists($name, $properties)) {
				continue;
			}

			$fromControlArgument = in_array($name, self::FROM_CONTROL_ARGUMENT, true);
			$certainty = $fromControlArgument
				? $this->controlArgumentCertaintyOf($name, $rendererClass)
				: $this->certaintyOf($name, $defaults[$name] ?? null);

			// getDefaultProperties() omits exactly the typed properties with no default, which getParameters() exports
			// only once written.
			$initialized = array_key_exists($name, $defaults);
			if (!$initialized && $certainty !== Certainty::HAPPENS) {
				$unknown = $this->unknownWriteOf($name, $rendererClass);
				if ($unknown !== null) {
					$vars[$name] = [
						'certainty' => Certainty::MAYBE,
						'type' => $properties[$name],
						'class' => $templateClass,
						'typed' => true,
						'maybe' => $unknown,
					];
				}

				continue;
			}

			if (!$initialized && !$this->writtenValueFits($templateClass, $name, $rendererClass)) {
				continue;
			}

			$certainty ??= Certainty::MAYBE;

			$vars[$name] = [
				'certainty' => $certainty,
				'type' => $fromControlArgument
					? $this->controlArgumentTypeOf($rendererClass, $properties[$name], $certainty)
					: $this->typeOf($name, $properties[$name]),
				'class' => $templateClass,
			];
		}

		return $vars;
	}

	/**
	 * The certainty of `control` or `presenter`, decided by the recorded `createTemplate()` control argument.
	 *
	 * @return Certainty::*|null null where not known
	 */
	private function controlArgumentCertaintyOf(string $name, string $rendererClass): ?string
	{
		$shape = $this->recordSource()->factsFor($rendererClass)->getCreateTemplateControl();

		if ($shape === PhpRenderFacts::CONTROL_NONE) {
			return Certainty::MAYBE;
		}

		if ($shape !== PhpRenderFacts::CONTROL_SELF) {
			return null;
		}

		// A plain control's presenter is runtime attachment state; a presenter's getPresenterIfExists() returns itself.
		return $name === self::VAR_CONTROL || RuntimeClasses::isA($rendererClass, Presenter::class)
			? Certainty::HAPPENS
			: null;
	}

	/**
	 * Why the factory may not write a key it is not known to write, null where it certainly does not (no control
	 * passed, a dependency the container does not wire).
	 */
	private function unknownWriteOf(string $name, string $rendererClass): ?string
	{
		if (in_array($name, self::FROM_CONTROL_ARGUMENT, true)) {
			$shape = $this->recordSource()->factsFor($rendererClass)->getCreateTemplateControl();
			if ($shape === PhpRenderFacts::CONTROL_NONE) {
				return null;
			}

			return $shape === PhpRenderFacts::CONTROL_SELF
				? sprintf('the template factory sets it only while %s is attached to a presenter', $rendererClass)
				: sprintf('the control %s creates its template for is not known', $rendererClass);
		}

		$dependency = self::FROM_DEPENDENCY[$name] ?? null;
		if ($dependency === null || $this->templateFactoryDefault->resolveWiring() !== null) {
			return null;
		}

		return sprintf(
			'the template factory sets it only where the container wires %s, not known without orisai.nette.latte.templateFactoryContainerLoader',
			self::DEPENDENCY_CLASSES[$dependency[0]],
		);
	}

	/**
	 * The declared type refined to the renderer's class where the declaration admits it and the factory certainly
	 * writes the key.
	 */
	private function controlArgumentTypeOf(string $rendererClass, string $declaredType, string $certainty): string
	{
		if ($certainty !== Certainty::HAPPENS) {
			return $declaredType;
		}

		return self::admits($declaredType, $rendererClass)
			? '\\' . $rendererClass
			: $declaredType;
	}

	/**
	 * @param mixed $default
	 * @return Certainty::*
	 */
	private function certaintyOf(string $name, $default): string
	{
		$dependency = self::FROM_DEPENDENCY[$name] ?? null;
		if ($dependency !== null) {
			return $this->wiredClassOf($dependency[0]) !== null ? Certainty::HAPPENS : Certainty::MAYBE;
		}

		// A non-null default too, for a template created without the factory.
		return in_array($name, self::NEVER_NULL_FROM_FACTORY, true) && $default !== null
			? Certainty::HAPPENS
			: Certainty::MAYBE;
	}

	/**
	 * The declared type refined to the wired dependency's class where the declaration admits it.
	 */
	private function typeOf(string $name, string $declaredType): string
	{
		$dependency = self::FROM_DEPENDENCY[$name] ?? null;
		if ($dependency === null || $dependency[1] === false) {
			return $declaredType;
		}

		$wired = $this->wiredClassOf($dependency[0]);
		if ($wired === null) {
			return $declaredType;
		}

		return self::admits($declaredType, $wired)
			? '\\' . $wired
			: $declaredType;
	}

	/**
	 * Whether the declared class or interface admits the class.
	 */
	private static function admits(string $declaredType, string $class): bool
	{
		$declaredClass = ltrim($declaredType, '\\');

		return RuntimeClasses::isClassOrInterface($declaredClass)
			&& RuntimeClasses::isA($class, $declaredClass);
	}

	/**
	 * Whether the factory's value fits the property's native type; an unknown value or an unmodelled type fits.
	 *
	 * @param class-string $templateClass
	 */
	private function writtenValueFits(string $templateClass, string $name, string $rendererClass): bool
	{
		$valueType = in_array($name, self::FROM_CONTROL_ARGUMENT, true)
			? $rendererClass
			: self::WRITTEN_VALUE_TYPES[$name] ?? $this->wiredClassOf(TemplateFactoryDefaultResolver::KEY_USER);

		if (
			$valueType === null
			|| (!in_array($valueType, self::WRITTEN_VALUE_TYPES, true) && !RuntimeClasses::isClass($valueType))
		) {
			return true;
		}

		return self::nativeTypeAccepts((new ReflectionProperty($templateClass, $name))->getType(), $valueType);
	}

	private static function nativeTypeAccepts(?ReflectionType $type, string $valueType): bool
	{
		if ($type === null) {
			return true; // @codeCoverageIgnore an untyped property has a default, so its written value is never asked
		}

		$members = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
		$isObject = $valueType !== 'string' && $valueType !== 'array';
		foreach ($members as $member) {
			if (!$member instanceof ReflectionNamedType) {
				return true;
			}

			$typeName = $member->getName();
			if (
				$typeName === 'mixed'
				|| $typeName === $valueType
				|| ($valueType === 'array' && $typeName === 'iterable')
				|| ($isObject && $typeName === 'object')
				|| ($isObject && !$member->isBuiltin() && RuntimeClasses::isA($valueType, $typeName))
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The presenter's public non-static `#[TemplateVariable]` properties, which `Presenter::sendTemplate()` copies onto
	 * the template.
	 *
	 * @return array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>
	 */
	private function templateVariablesOf(string $rendererClass): array
	{
		if (array_key_exists($rendererClass, $this->templateVariables)) {
			return $this->templateVariables[$rendererClass];
		}

		$vars = [];
		if (
			!ScriptUnit::is($rendererClass)
			&& class_exists(TemplateVariable::class)
			&& RuntimeClasses::isA($rendererClass, Presenter::class)
		) {
			$renderer = new ReflectionClass($rendererClass);
			foreach ($renderer->getProperties() as $property) {
				if (
					!$property->isPublic()
					|| $property->isStatic()
					|| !method_exists($property, 'getAttributes')
					|| $property->getAttributes(TemplateVariable::class) === []
				) {
					continue;
				}

				$vars[$property->getName()] = [
					'certainty' => Certainty::HAPPENS,
					'type' => PropertyTypeResolver::resolve($property, $renderer),
					'class' => $property->getDeclaringClass()->getName(),
				];
			}
		}

		return $this->templateVariables[$rendererClass] = $vars;
	}

	private function wiredClassOf(string $key): ?string
	{
		$wiring = $this->templateFactoryDefault->resolveWiring();

		return $wiring === null ? null : ($wiring[$key] ?? null);
	}

	/**
	 * @param list<array{string, string|null, array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>}> $renderers
	 * @return array<string, array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}>
	 */
	private static function joinedRenderers(array $renderers): array
	{
		$names = [];
		foreach ($renderers as [, , $vars]) {
			foreach ($vars as $name => $_) {
				$names[$name] = true;
			}
		}

		$joined = [];
		foreach (array_keys($names) as $name) {
			$entry = null;
			$lacking = null;
			foreach ($renderers as [$className, $templateClass, $vars]) {
				if (!isset($vars[$name])) {
					$lacking ??= $templateClass === null
						? sprintf('the template class of %s is not known', $className)
						: sprintf('the template class %s of %s does not declare it', $templateClass, $className);

					continue;
				}

				$entry = $entry === null ? $vars[$name] : self::intersect($entry, $vars[$name]);
			}

			if ($entry === null) {
				continue; // @codeCoverageIgnore every name comes from the variables of a renderer
			}

			if ($lacking !== null) {
				$entry['maybe'] = $lacking;
			}

			$joined[$name] = $entry;
		}

		return $joined;
	}

	/**
	 * @param array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string} $entry
	 * @param array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string} $other
	 * @return array{certainty: Certainty::*, type: string, class: string, typed?: true, maybe?: string}
	 */
	private static function intersect(array $entry, array $other): array
	{
		$classes = [$entry['class'] => true, $other['class'] => true];
		$classNames = array_keys($classes);
		sort($classNames, SORT_STRING);

		$joined = [
			'certainty' => Certainty::join($entry['certainty'], $other['certainty']),
			'type' => CommonClassAncestor::of($entry['type'], $other['type']),
			'class' => implode('+', $classNames),
		];
		// Never null where neither side is: a typed property possibly unwritten is absent, not null.
		if (
			$joined['certainty'] !== Certainty::HAPPENS
			&& ($entry['certainty'] === Certainty::HAPPENS || isset($entry['typed']))
			&& ($other['certainty'] === Certainty::HAPPENS || isset($other['typed']))
		) {
			$joined['typed'] = true;
		}

		$maybe = $entry['maybe'] ?? $other['maybe'] ?? null;
		if ($maybe !== null) {
			$joined['maybe'] = $maybe;
		}

		return $joined;
	}

	private function nullable(string $type): string
	{
		$lower = strtolower($type);
		if ($lower === 'mixed' || $lower === 'null' || strpos($type, '?') === 0) {
			return $type;
		}

		if (strpos($lower, 'null') !== false || strpos($lower, 'mixed') !== false) {
			return $this->typeUnion()->of([$type, 'null']);
		}

		// A callable shape re-parses with different precedence when joined by a bare `|`.
		$member = strpos($type, ':') === false && strpos($type, '(') === false ? $type : '(' . $type . ')';

		return $member . '|null';
	}

	private function recordSource(): DiscoveryRecordSource
	{
		if ($this->recordSource === null) {
			$recordSource = $this->container->getService(self::RECORD_SOURCE_SERVICE_NAME);
			if (!$recordSource instanceof DiscoveryRecordSource) {
				// @codeCoverageIgnoreStart the extension wires the service to this class
				throw new LogicException(
					self::RECORD_SOURCE_SERVICE_NAME . ' must be a DiscoveryRecordSource service.',
				);
				// @codeCoverageIgnoreEnd
			}

			$this->recordSource = $recordSource;
		}

		return $this->recordSource;
	}

	private function judge(): PairingJudge
	{
		if ($this->judge === null) {
			$judge = $this->container->getService(self::PAIRING_JUDGE_SERVICE_NAME);
			if (!$judge instanceof PairingJudge) {
				// @codeCoverageIgnoreStart the extension wires the service to this class
				throw new LogicException(self::PAIRING_JUDGE_SERVICE_NAME . ' must be a PairingJudge service.');
				// @codeCoverageIgnoreEnd
			}

			$this->judge = $judge;
		}

		return $this->judge;
	}

	private function typeUnion(): TypeDescriptionUnion
	{
		return $this->typeUnion ??= new TypeDescriptionUnion($this->container->getByType(TypeStringResolver::class));
	}

}
