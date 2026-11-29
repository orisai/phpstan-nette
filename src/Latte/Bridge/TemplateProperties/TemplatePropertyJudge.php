<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Latte\Bridge\TemplateProperties;

use Nette\Application\Attributes\TemplateVariable;
use Nette\Application\UI\Control as UiControl;
use Nette\Application\UI\Presenter as UiPresenter;
use Nette\Application\UI\Template as UiTemplate;
use OriPhpstan\Nette\Latte\Bridge\PhpRenderFacts;
use OriPhpstan\Nette\Latte\Bridge\RenderContextFact;
use OriPhpstan\Nette\Latte\Bridge\ScriptUnit;
use OriPhpstan\Nette\Latte\Bridge\TemplateClassFact;
use OriPhpstan\Nette\Latte\Bridge\TemplateFactoryDefaultResolver;
use OriPhpstan\Nette\Latte\Cache\LatteCodeVersion;
use OriPhpstan\Nette\Latte\Includes\FirstPartyPaths;
use OriPhpstan\Trace\Support\OpenQuestions;
use OriPhpstan\Trace\Support\ProjectInstalledVersions;
use OriPhpstan\Trace\Support\TestCode;
use OriPhpstan\Trace\Support\TokenFactsStore;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ArrayType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use function array_keys;
use function array_shift;
use function array_slice;
use function basename;
use function class_exists;
use function count;
use function file;
use function implode;
use function in_array;
use function ksort;
use function min;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function serialize;
use function sha1;
use function sort;
use function sprintf;
use function strncmp;
use function strpos;
use function strrpos;
use function strtolower;
use function substr;
use function ucfirst;
use function usort;
use function version_compare;
use const SORT_STRING;

// Which typed properties of a first-party template class are assigned on every way it is rendered (design rulings,
// "Template properties"). A template class is judged when every class that may create it is a renderer the trace
// follows (its render contexts) and no other first-party file names it; a property is then initialised when every
// render of every such renderer assigns it before the render, and reported at the renderer where one of its own renders
// does not. Everything else is left to PHPStan's own property.uninitialized.
/**
 * @phpstan-import-type Answers from TemplatePropertyStore
 * @phpstan-import-type Finding from TemplatePropertyStore
 */
final class TemplatePropertyJudge
{

	public const FORMAT_VERSION = 2;

	// nette/application assigns the factory's variables without catching a TypeError before this version.
	private const SKIPPING_MISMATCH_SINCE = '3.2.7';

	private const ASSIGNED = 'assigned';

	private const MAYBE = 'maybe';

	private const MISSING = 'missing';

	private const UNKNOWN = 'unknown';

	private const MISMATCH = 'mismatch';

	private const ATTACHED = 'attached';

	private const OUTSIDE = 'outside';

	private TemplatePropertyStore $store;

	private ReflectionProvider $reflectionProvider;

	private TemplateFactoryDefaultResolver $templateFactoryDefault;

	private OpenQuestions $questions;

	private FirstPartyPaths $firstPartyPaths;

	private TokenFactsStore $tokenFacts;

	private Parser $parser;

	private TestCode $testCode;

	private ?string $applicationVersion;

	/** @var list<string> */
	private array $files = [];

	/** @var array<string, FileUses> */
	private array $fileUses = [];

	/** @var array<string, array{self::ATTACHED|self::OUTSIDE|self::UNKNOWN, string|null, list<string>}> */
	private array $attachments = [];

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
		Parser $parser,
		TestCode $testCode,
		ProjectInstalledVersions $installedVersions
	)
	{
		$this->store = $store;
		$this->reflectionProvider = $reflectionProvider;
		$this->templateFactoryDefault = $templateFactoryDefault;
		$this->questions = $questions;
		$this->firstPartyPaths = new FirstPartyPaths($firstPartyPaths);
		$this->tokenFacts = $tokenFacts;
		$this->parser = $parser;
		$this->testCode = $testCode;
		$this->applicationVersion = $installedVersions->getVersion('nette/application');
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
			$this->applicationVersion,
		]));
		if ($this->store->key() === $key) {
			return;
		}

		$this->questions->computing('template properties');
		$this->files = $files;
		try {
			$this->store->replace($key, $this->answers($renderers, $files));
		} finally {
			$this->files = [];
			$this->fileUses = [];
			$this->attachments = [];
		}
	}

	/**
	 * @param array<string, PhpRenderFacts> $renderers
	 * @param list<string> $files
	 * @return Answers
	 */
	private function answers(array $renderers, array $files): array
	{
		/** @var array<string, array<string, bool>> $renderersOf */
		$renderersOf = [];
		/** @var array<string, true> $blocked */
		$blocked = [];
		foreach ($renderers as $name => $facts) {
			if (ScriptUnit::is($name) || !$this->reflectionProvider->hasClass($name)) {
				continue;
			}

			$renderer = $this->reflectionProvider->getClass($name);
			if ($renderer->isAbstract()) {
				continue;
			}

			[$own, $atSites, $followed] = $this->creations($renderer, $facts);
			foreach ([[$atSites, false], [$own, true]] as [$creates, $isOwn]) {
				foreach ($creates as $created) {
					foreach ($this->lineage($created) as $templateClass) {
						$renderersOf[$templateClass][$name] = ($renderersOf[$templateClass][$name] ?? false) || $isOwn;
						if (!$followed) {
							$blocked[$templateClass] = true;
						}
					}
				}
			}
		}

		ksort($renderersOf, SORT_STRING);
		$classes = [];
		$findings = [];
		foreach ($renderersOf as $templateClass => $names) {
			if (isset($blocked[$templateClass])) {
				continue;
			}

			ksort($names, SORT_STRING);
			$judged = [];
			foreach ($names as $name => $own) {
				$judged[$name] = [$renderers[$name], $own];
			}

			$allowed = $this->allowedFiles($templateClass, $judged, $files);
			if ($allowed === null) {
				continue;
			}

			foreach ($this->judgedProperties($templateClass) as $property) {
				$verdict = $this->judgeProperty($templateClass, $property, $judged, $allowed, $files);
				if ($verdict === null) {
					continue;
				}

				if ($verdict === []) {
					$classes[$templateClass][$property] = TemplatePropertyStore::INITIALISED;

					continue;
				}

				$classes[$templateClass][$property] = TemplatePropertyStore::REPORTED;
				foreach ($verdict as $renderer => $finding) {
					$findings[$renderer][] = $finding;
				}
			}
		}

		ksort($findings, SORT_STRING);

		return ['classes' => $classes, 'findings' => $findings];
	}

	// The classes a renderer may create its templates of, its own and those it creates at a site, and whether its render
	// contexts are every way it renders them.

	/**
	 * @return array{list<string>, list<string>, bool}
	 */
	private function creations(ClassReflection $renderer, PhpRenderFacts $facts): array
	{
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
			$base = (string) preg_replace('#Presenter$#', '', $renderer->getName());
			$creates[] = $base . 'Template';
			foreach (array_keys($facts->getViews()) as $view) {
				if ($this->isTemplateClass($base . ucfirst($view) . 'Template')) {
					$creates[] = $base . ucfirst($view) . 'Template';
					$followed = false;
				}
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

		return [$creates, $atSites, $followed];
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

	// The first-party template classes an object of the class is: the class and its ancestors.

	/**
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
			if ($file !== null && $this->firstPartyPaths->contains($file)) {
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

	// The files that may name the template class: its own and its subclasses', and the files the traces of its
	// renderers read. Null when another first-party file may create the template, render it or hand it on; a file only
	// reading or writing its properties is no reason (a write is namedOutside()'s), and neither is test code unless it
	// counts (component.adds.fromTests).

	/**
	 * @param array<string, array{PhpRenderFacts, bool}> $renderers
	 * @param list<string> $files
	 * @return array<string, true>|null
	 */
	private function allowedFiles(string $templateClass, array $renderers, array $files): ?array
	{
		$allowed = [];
		foreach ($renderers as [$facts]) {
			foreach ($facts->getReadSet() as $file) {
				$allowed[$file] = true;
			}
		}

		$name = self::shortName($templateClass);
		foreach ($files as $file) {
			if (isset($allowed[$file]) || !$this->tokenFacts->mentions($file, $name)) {
				continue;
			}

			if ($this->declaresSubclass($file, $templateClass)) {
				$allowed[$file] = true;

				continue;
			}

			if (!$this->testCode->isExcluded($file) && $this->mayCreateOrHandOn($this->usesOf($file), $templateClass)) {
				return null;
			}
		}

		return $allowed;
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
				&& in_array($class, $this->resolved($use['classes']), true)
			) {
				return true;
			}
		}

		return false;
	}

	// The classes a use's value may be, a method's result ("class::method") resolved by its declared return type.

	/**
	 * @param list<string> $classes
	 * @return list<string>
	 */
	private function resolved(array $classes): array
	{
		$resolved = [];
		foreach ($classes as $class) {
			$separator = strpos($class, '::');
			if ($separator === false) {
				$resolved[] = $class;

				continue;
			}

			$owner = substr($class, 0, $separator);
			$method = substr($class, $separator + 2);
			if (
				!$this->reflectionProvider->hasClass($owner)
				|| !$this->reflectionProvider->getClass($owner)->hasNativeMethod($method)
			) {
				$resolved[] = FileUses::UNKNOWN;

				continue;
			}

			$names = [];
			foreach ($this->reflectionProvider->getClass($owner)->getNativeMethod($method)->getVariants() as $variant) {
				foreach ($variant->getReturnType()->getObjectClassNames() as $returned) {
					$names[] = strtolower($returned);
				}
			}

			foreach ($names === [] ? [FileUses::UNKNOWN] : $names as $returned) {
				$resolved[] = $returned;
			}
		}

		return $resolved;
	}

	private function usesOf(string $file): FileUses
	{
		if (!isset($this->fileUses[$file])) {
			try {
				$ast = $this->parser->parseFile($file);
			} catch (ParserErrorsException $e) {
				$ast = [];
			}

			$this->fileUses[$file] = FileUses::of($ast);
		}

		return $this->fileUses[$file];
	}

	// The properties PHPStan reports as uninitialized unless something assigns them: natively typed, without a default,
	// not static, not promoted or readonly, and not written by a constructor of the class itself.

	/**
	 * @return list<string>
	 */
	private function judgedProperties(string $templateClass): array
	{
		$native = $this->reflectionProvider->getClass($templateClass)->getNativeReflection();
		$constructor = $native->getConstructor();
		$constructorSource = '';
		if ($constructor !== null && $constructor->getDeclaringClass()->getName() === $templateClass) {
			$file = $constructor->getFileName();
			$start = $constructor->getStartLine();
			$end = $constructor->getEndLine();
			$lines = $file === false || $start === false || $end === false ? false : @file($file);
			$constructorSource = $lines === false
				? ''
				: implode(
					'',
					array_slice($lines, $start - 1, $end - $start + 1),
				);
		}

		$properties = [];
		foreach ($native->getProperties() as $property) {
			$name = $property->getName();
			if (
				$property->getDeclaringClass()->getName() !== $templateClass
				|| $property->isStatic()
				|| !$property->hasType()
				|| $property->hasDefaultValue()
				|| $property->isPromoted()
				|| $property->isReadOnly()
				|| preg_match('~\$this\s*->\s*' . preg_quote($name, '~') . '\b~', $constructorSource) === 1
			) {
				continue;
			}

			$properties[] = $name;
		}

		sort($properties, SORT_STRING);

		return $properties;
	}

	// Null leaves the property to PHPStan, an empty list says it is initialised, otherwise the finding at each renderer
	// whose own renders do not all assign it, or whose template factory cannot assign it.

	/**
	 * @param array<string, array{PhpRenderFacts, bool}> $renderers
	 * @param array<string, true> $allowed
	 * @param list<string> $files
	 * @return array<string, Finding>|null
	 */
	private function judgeProperty(
		string $templateClass,
		string $property,
		array $renderers,
		array $allowed,
		array $files
	): ?array
	{
		$findings = [];
		$outside = null;
		foreach ($renderers as $renderer => [$facts, $own]) {
			$failing = [];
			$touched = false;
			$tip = null;
			$mismatch = null;
			foreach ($facts->getRenderContexts() as $context) {
				if ($context->isEngine() || ($context->isOwn() && !$own)) {
					continue;
				}

				[$state, $reason] = $this->stateOf($templateClass, $property, $renderer, $facts, $context);
				if ($state === self::ASSIGNED) {
					$touched = true;

					continue;
				}

				if ($state === self::MISMATCH) {
					$mismatch = $reason;

					break;
				}

				if ($state === self::UNKNOWN || !$context->isOwn()) {
					return null;
				}

				if ($state === self::MAYBE) {
					$touched = true;
					$tip ??= $reason;
				}

				$failing[] = $context->getLabel();
			}

			if ($mismatch !== null) {
				$findings[$renderer] = [
					'kind' => TemplatePropertyStore::KIND_TYPE_ERROR,
					'template' => $templateClass,
					'property' => $property,
					'certain' => true,
					'path' => '',
					'others' => 0,
					'tip' => $mismatch,
				];

				continue;
			}

			if ($failing === []) {
				continue;
			}

			sort($failing, SORT_STRING);
			$certain = !$touched;
			if ($certain) {
				$outside ??= $this->writtenOutside($templateClass, $property, $allowed, $files) ?? false;
				if ($outside !== false) {
					$certain = false;
					$tip = sprintf(
						'%s, outside the render paths, may write $%s on a template.',
						$outside,
						$property,
					);
				}
			}

			$findings[$renderer] = [
				'kind' => TemplatePropertyStore::KIND_UNINITIALIZED,
				'template' => $templateClass,
				'property' => $property,
				'certain' => $certain,
				'path' => $failing[0],
				'others' => count($failing) - 1,
				'tip' => $tip,
			];
		}

		return $findings;
	}

	/**
	 * @return array{self::*, string|null}
	 */
	private function stateOf(
		string $templateClass,
		string $property,
		string $renderer,
		PhpRenderFacts $facts,
		RenderContextFact $context
	): array
	{
		$factory = $context->isOwn() || self::createsOthersThroughTheFactory($facts)
			? $this->factoryAssigns($templateClass, $property, $renderer, $facts)
			: null;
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

		if ($factory !== null && $factory[0] !== self::MAYBE) {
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

	// The templates a renderer creates besides its own come from the template factory, unless one comes from a static
	// create().
	private static function createsOthersThroughTheFactory(PhpRenderFacts $facts): bool
	{
		foreach ($facts->getTemplateClassCandidates() as $candidate) {
			if ($candidate->getChannel() === TemplateClassFact::CHANNEL_FACTORY_STATIC) {
				return false;
			}
		}

		return true;
	}

	// What the template factory writes into a template it creates for the renderer (TemplateFactory::createTemplate():
	// each non-null value of a declared property; before nette/application 3.2.7 a value the property's type rejects
	// throws a TypeError, since then it is skipped), and Presenter::sendTemplate()'s #[TemplateVariable] properties:
	// assigned, a mismatch naming the value, maybe with the reason, unknown where it depends on what the analysis cannot
	// see, null where it writes nothing.

	/**
	 * @return array{self::ASSIGNED|self::UNKNOWN|self::MAYBE|self::MISMATCH, string|null}|null
	 */
	private function factoryAssigns(
		string $templateClass,
		string $property,
		string $renderer,
		PhpRenderFacts $facts
	): ?array
	{
		$rendererReflection = $this->reflectionProvider->getClass($renderer);
		$presenter = $rendererReflection->is(UiPresenter::class);
		if (
			$presenter
			&& class_exists(TemplateVariable::class)
			&& $rendererReflection->hasNativeProperty($property)
			&& $rendererReflection->getNativeReflection()->getProperty($property)->getAttributes(
				TemplateVariable::class,
			) !== []
		) {
			return [self::ASSIGNED, null];
		}

		$control = $facts->getCreateTemplateControl();
		if (!in_array($control, [PhpRenderFacts::CONTROL_SELF, PhpRenderFacts::CONTROL_NONE], true)) {
			return null;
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

				[$attachment, $site, $roots] = $this->attachment($renderer);
				if ($attachment === self::OUTSIDE) {
					return [self::MAYBE, sprintf(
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

	// Whether the control is attached to a presenter whenever it renders: every first-party creation of it is a component
	// factory (createComponent<Name>()) of a presenter or of a control attached itself, or an addComponent() of one, and no
	// first-party file renders or hands on an object of it otherwise; a render() of a variable the same body attached
	// on an earlier line renders it attached. Outside names the site rendering it outside a presenter; test code counts
	// only with component.adds.fromTests.

	/**
	 * @return array{self::ATTACHED|self::OUTSIDE|self::UNKNOWN, string|null, list<string>}
	 */
	private function attachment(string $control): array
	{
		if (isset($this->attachments[$control])) {
			return $this->attachments[$control];
		}

		$this->attachments[$control] = [self::UNKNOWN, null, []];
		$lower = strtolower($control);
		$creators = [];
		$unknown = false;
		$outside = [];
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

				$attachedAt = [];
				foreach ($uses->uses() as $use) {
					if ($use['kind'] !== 'attach' || !in_array($lower, $this->resolved($use['classes']), true)) {
						continue;
					}

					$key = $use['class'] . '::' . $use['method'] . '$' . $use['variable'];
					$attachedAt[$key] = min($attachedAt[$key] ?? $use['line'], $use['line']);
					foreach ($this->resolved($use['receivers']) as $receiver) {
						if ($receiver === FileUses::UNKNOWN || $receiver === FileUses::TEMPLATE) {
							$unknown = true;
						} else {
							$creators[$receiver] = true;
						}
					}
				}

				foreach ($uses->uses() as $use) {
					if ($use['kind'] === 'attach' || !in_array($lower, $this->resolved($use['classes']), true)) {
						continue;
					}

					$method = $use['method'] ?? '';
					if ($use['kind'] === 'call' && strncmp((string) $use['member'], 'render', 6) === 0) {
						$attached = $use['variable'] === null
							? null
							: $attachedAt[$use['class'] . '::' . $use['method'] . '$' . $use['variable']] ?? null;
						if ($attached === null || $attached >= $use['line']) {
							$outside[] = sprintf('%s:%d', basename($file), $use['line']);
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

			return $this->attachments[$control] = [self::OUTSIDE, $outside[0], []];
		}

		if ($unknown || $creators === []) {
			return $this->attachments[$control] = [self::UNKNOWN, null, []];
		}

		ksort($creators, SORT_STRING);
		$roots = [];
		foreach (array_keys($creators) as $creator) {
			if (!$this->reflectionProvider->hasClass($creator)) {
				return $this->attachments[$control] = [self::UNKNOWN, null, []];
			}

			$reflection = $this->reflectionProvider->getClass($creator);
			if ($reflection->is(UiPresenter::class)) {
				$roots[] = $reflection->getName();

				continue;
			}

			if (!$reflection->is(UiControl::class)) {
				return $this->attachments[$control] = [self::UNKNOWN, null, []];
			}

			[$state, $site, $parentRoots] = $this->attachment($reflection->getName());
			if ($state !== self::ATTACHED) {
				return $this->attachments[$control] = [$state, $site, []];
			}

			foreach ($parentRoots as $root) {
				$roots[] = $root;
			}
		}

		return $this->attachments[$control] = [self::ATTACHED, null, $roots];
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
		$mentioning = [];
		foreach ($this->files as $file) {
			if ($this->tokenFacts->mentions($file, $lowercaseName)) {
				$mentioning[] = $file;
			}
		}

		return $mentioning;
	}

	// The first site outside the render paths that may write the property onto an object of the template class: a
	// write of `->property` on a value declared as the class or one of its supertypes, a template the trace knows the
	// call of, or a value of unknown class in a file naming such a type or an onCreate handler.

	/**
	 * @param array<string, true> $allowed
	 * @param list<string> $files
	 */
	private function writtenOutside(string $templateClass, string $property, array $allowed, array $files): ?string
	{
		$types = [FileUses::TEMPLATE => true];
		foreach ($this->reflectionProvider->getClass($templateClass)->getAncestors() as $ancestor) {
			$types[strtolower($ancestor->getName())] = true;
		}

		$sites = [];
		foreach ($files as $file) {
			if (
				isset($allowed[$file])
				|| $this->testCode->isExcluded($file)
				|| !$this->tokenFacts->mentions($file, strtolower($property))
			) {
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

				foreach ($this->resolved($use['classes']) as $class) {
					if (isset($types[$class]) || $class === FileUses::UNKNOWN && $named) {
						$sites[] = [$file, $use['line']];

						break;
					}
				}
			}
		}

		if ($sites === []) {
			return null;
		}

		usort($sites, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

		return sprintf('%s:%d', basename($sites[0][0]), $sites[0][1]);
	}

	private static function shortName(string $class): string
	{
		$separator = strrpos($class, '\\');

		return strtolower($separator === false ? $class : substr($class, $separator + 1));
	}

}
