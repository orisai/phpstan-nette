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
use OriPhpstan\Nette\Tracing\Support\OpenQuestions;
use OriPhpstan\Nette\Tracing\Support\TokenFactsStore;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\ArrayType;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use function array_keys;
use function array_slice;
use function basename;
use function class_exists;
use function count;
use function file;
use function implode;
use function in_array;
use function ksort;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function serialize;
use function sha1;
use function sort;
use function sprintf;
use function strrpos;
use function strtolower;
use function substr;
use function ucfirst;
use function usort;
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

	public const FORMAT_VERSION = 1;

	private const ASSIGNED = 'assigned';

	private const MAYBE = 'maybe';

	private const MISSING = 'missing';

	private const UNKNOWN = 'unknown';

	// The names a write onto a template object from outside the render paths spells besides the property.
	private const TEMPLATE_NAMES = ['template', 'gettemplate', 'oncreate'];

	private TemplatePropertyStore $store;

	private ReflectionProvider $reflectionProvider;

	private TemplateFactoryDefaultResolver $templateFactoryDefault;

	private OpenQuestions $questions;

	private FirstPartyPaths $firstPartyPaths;

	private TokenFactsStore $tokenFacts;

	/**
	 * @param list<string> $firstPartyPaths
	 */
	public function __construct(
		TemplatePropertyStore $store,
		ReflectionProvider $reflectionProvider,
		TemplateFactoryDefaultResolver $templateFactoryDefault,
		OpenQuestions $questions,
		array $firstPartyPaths,
		TokenFactsStore $tokenFacts
	)
	{
		$this->store = $store;
		$this->reflectionProvider = $reflectionProvider;
		$this->templateFactoryDefault = $templateFactoryDefault;
		$this->questions = $questions;
		$this->firstPartyPaths = new FirstPartyPaths($firstPartyPaths);
		$this->tokenFacts = $tokenFacts;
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
			$digests[$file] = $this->tokenFacts->digestOf($file);
		}

		$key = sha1(serialize([
			self::FORMAT_VERSION,
			LatteCodeVersion::get(),
			$hashes,
			$digests,
			$this->templateFactoryDefault->resolve(),
			$this->templateFactoryDefault->resolveWiring(),
		]));
		if ($this->store->key() === $key) {
			return;
		}

		$this->questions->computing('template properties');
		$this->store->replace($key, $this->answers($renderers, $files));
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
	// renderers read. Null when another first-party file names it - it may create or render the template elsewhere.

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

			foreach ($this->tokenFacts->declarationsIn($file) as [$declared]) {
				if (
					$this->reflectionProvider->hasClass($declared)
					&& $this->reflectionProvider->getClass($declared)->is($templateClass)
				) {
					$allowed[$file] = true;
				}
			}

			if (!isset($allowed[$file])) {
				return null;
			}
		}

		return $allowed;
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
	// whose own renders do not all assign it.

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
			foreach ($facts->getRenderContexts() as $context) {
				if ($context->isEngine() || ($context->isOwn() && !$own)) {
					continue;
				}

				[$state, $reason] = $this->stateOf($templateClass, $property, $renderer, $facts, $context);
				if ($state === self::ASSIGNED) {
					$touched = true;

					continue;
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

			if ($failing === []) {
				continue;
			}

			sort($failing, SORT_STRING);
			$certain = !$touched;
			if ($certain) {
				$outside ??= $this->namedOutside($templateClass, $property, $allowed, $files);
				if ($outside !== false) {
					$certain = false;
					$tip = sprintf(
						'%s, outside the render paths, names $%s and a template.',
						basename($outside),
						$property,
					);
				}
			}

			$findings[$renderer] = [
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
		$assignment = $context->getVariables()[$property] ?? null;
		if ($assignment !== null && $assignment['always']) {
			return [self::ASSIGNED, null];
		}

		if ($context->isOwn() || self::createsOthersThroughTheFactory($facts)) {
			$factory = $this->factoryAssigns($templateClass, $property, $renderer, $facts);
			if ($factory !== null) {
				return [$factory, null];
			}
		}

		if ($assignment !== null) {
			return [self::MAYBE, $assignment['reason'] === null ? null : sprintf(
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

		return [self::MISSING, null];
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

	// What the template factory writes into a template it creates for the renderer (TemplateFactory::createTemplate(),
	// the same on every supported nette/application line), and Presenter::sendTemplate()'s #[TemplateVariable]
	// properties: assigned, unknown where it depends on what the analysis cannot see, null where it writes nothing.

	/**
	 * @return self::ASSIGNED|self::UNKNOWN|null
	 */
	private function factoryAssigns(
		string $templateClass,
		string $property,
		string $renderer,
		PhpRenderFacts $facts
	): ?string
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
			return self::ASSIGNED;
		}

		$control = $facts->getCreateTemplateControl();
		if (!in_array($control, [PhpRenderFacts::CONTROL_SELF, PhpRenderFacts::CONTROL_NONE], true)) {
			return null;
		}

		$type = $this->reflectionProvider->getClass($templateClass)->getNativeProperty($property)->getNativeType();
		switch ($property) {
			case 'flashes':
				return self::fits($type, new ArrayType(new MixedType(), new MixedType()));
			case 'control':
				return $control === PhpRenderFacts::CONTROL_SELF ? self::fits($type, new ObjectType($renderer)) : null;
			case 'presenter':
				if ($control !== PhpRenderFacts::CONTROL_SELF) {
					return null;
				}

				return $presenter ? self::fits($type, new ObjectType($renderer)) : self::UNKNOWN;
			case 'user':
			case 'baseUrl':
			case 'basePath':
				$wiring = $this->templateFactoryDefault->resolveWiring();
				if ($wiring === null) {
					return self::UNKNOWN;
				}

				$wired = $wiring[$property === 'user' ? TemplateFactoryDefaultResolver::KEY_USER : TemplateFactoryDefaultResolver::KEY_HTTP_REQUEST] ?? null;
				if ($wired === null) {
					return null;
				}

				return self::fits($type, $property === 'user' ? new ObjectType($wired) : new StringType());
			default:
				return null;
		}
	}

	/**
	 * @return self::ASSIGNED|null
	 */
	private static function fits(Type $type, Type $value): ?string
	{
		return $type->isSuperTypeOf($value)->yes() ? self::ASSIGNED : null;
	}

	// The first file outside the render paths that may write the property onto a template object, false for none: it
	// names the property and a template.

	/**
	 * @param array<string, true> $allowed
	 * @param list<string> $files
	 * @return string|false
	 */
	private function namedOutside(string $templateClass, string $property, array $allowed, array $files)
	{
		$names = self::TEMPLATE_NAMES;
		foreach ($this->reflectionProvider->getClass($templateClass)->getAncestors() as $ancestor) {
			$names[] = self::shortName($ancestor->getName());
		}

		$property = strtolower($property);
		$outside = [];
		foreach ($files as $file) {
			if (isset($allowed[$file]) || !$this->tokenFacts->mentions($file, $property)) {
				continue;
			}

			foreach ($names as $name) {
				if ($this->tokenFacts->mentions($file, $name)) {
					$outside[] = $file;

					break;
				}
			}
		}

		if ($outside === []) {
			return false;
		}

		usort($outside, static fn (string $a, string $b): int => $a <=> $b);

		return $outside[0];
	}

	private static function shortName(string $class): string
	{
		$separator = strrpos($class, '\\');

		return strtolower($separator === false ? $class : substr($class, $separator + 1));
	}

}
