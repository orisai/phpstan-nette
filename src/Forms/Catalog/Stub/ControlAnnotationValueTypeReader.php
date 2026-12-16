<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog\Stub;

use Nette\ComponentModel\IComponent;
use OriPhpstan\Nette\Forms\Cache\DependencyRecorder;
use OriPhpstan\Nette\Forms\Catalog\BuiltInModifiers;
use OriPhpstan\Nette\Forms\Catalog\ChoiceModel;
use OriPhpstan\Nette\Forms\Catalog\ComponentClassName;
use OriPhpstan\Nette\Forms\Catalog\FormAddsSpec;
use OriPhpstan\Nette\Forms\Catalog\FormAddsViolation;
use OriPhpstan\Nette\Forms\Catalog\ReplicatorMeta;
use OriPhpstan\Nette\Forms\Catalog\RuleCastType;
use OriPhpstan\Nette\Forms\Catalog\WizardMeta;
use OriPhpstan\Nette\Support\Tag\InheritedTags;
use OriPhpstan\Nette\Support\Tag\MethodTag;
use OriPhpstan\Nette\Support\Tag\ResolvedTag;
use OriPhpstan\Nette\Support\Tag\TagFiles;
use OriPhpstan\Nette\Support\Tag\TextValue;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\PhpDoc\TypeStringResolver;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\MixedType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StaticType;
use PHPStan\Type\Type;
use function array_values;
use function count;
use function explode;
use function in_array;
use function ltrim;
use function preg_match;
use function preg_match_all;
use function preg_replace;
use function rtrim;
use function strpos;
use function strtolower;
use function substr;
use function trim;

final class ControlAnnotationValueTypeReader
{

	public const MODIFIER_NULLABLE = 'nullable';

	public const MODIFIER_REQUIRED = 'required';

	private const TAG = '/@orisai-nette-form-read-type\s+(\S+)/';

	private const WRITE_TAG = '/@orisai-nette-form-write-type\s+(\S+)/';

	private const WRITE_SPEC_TAG = '/@orisai-nette-form-write-spec\s+(\S+)/';

	public const READ_BY_ARG_TAG = '/@orisai-nette-form-read-by-arg\s+(.+)/';

	private const READ_BY_ARG_DEFAULT = '*';

	private const RULE_CAST_TAG = '/@orisai-nette-form-rule-cast\s+(\S+)\s+(\S+)\s+(\S+)/';

	private const CHOICE_TAG = '/@orisai-nette-form-choice\s+(single|multi)\s+(\S+)/';

	private const CHOICE_OPEN_TAG = '/@orisai-nette-form-choice-open\s+(\S+)/';

	private const REPLICATOR_TAG = '/@orisai-nette-form-replicator\s+(\d+)(?:[^\S\n]+([\\\\\w]+))?/';

	private const WIZARD_TAG = '/@orisai-nette-form-wizard(?:[^\S\n]+(\w+))?/';

	private const WIZARD_DEFAULT_STEP_PREFIX = 'createStep';

	public const ADDS_TAG_NAME = '@orisai-nette-form-adds';

	/**
	 * One adds-tag occurrence opening a docblock line, capturing the whole tail for ADDS_OPERANDS to parse or reject.
	 */
	private const ADDS_TAG = '~^[^\S\n]*(?:/\*\*+|\*)?[^\S\n]*@orisai-nette-form-adds(?![\w-])([^\n]*)~m';

	private const ADDS_OPERANDS = '/^\$(\w+)(?:[^\S\n]+([\\\\\w]+))?$/';

	private const FORMS_CONTAINER = 'Nette\Forms\Container';

	private ReflectionProvider $reflectionProvider;

	private ?DependencyRecorder $recorder;

	private ?AddsTag $addsTag = null;

	private TagFiles $tagFiles;

	/** @var array<string, list<string>> the files declaring each class and its traits */
	private array $classFiles = [];

	/** @var array<string, array{ResolvedTag, list<ClassReflection>}> */
	private array $resolved = [];

	private TypeStringResolver $typeStringResolver;

	/** @var list<string> */
	private array $catalogs;

	/**
	 * @param list<string> $catalogs
	 */
	public function __construct(
		ReflectionProvider $reflectionProvider,
		TypeStringResolver $typeStringResolver,
		TagFiles $tagFiles,
		array $catalogs = [],
		?DependencyRecorder $recorder = null
	)
	{
		$this->reflectionProvider = $reflectionProvider;
		$this->typeStringResolver = $typeStringResolver;
		$this->tagFiles = $tagFiles;
		$this->catalogs = $catalogs;
		$this->recorder = $recorder;
	}

	/**
	 * @template T
	 * @param callable(): T $compute
	 * @return T
	 */
	public function trackDependencies(DependencyTracker $tracker, callable $compute)
	{
		return $this->recorder === null ? $compute() : $this->recorder->track($tracker, $compute);
	}

	/**
	 * Records the files of the class and its traits as dependencies of the active frames.
	 */
	private function recordClass(ClassReflection $class): void
	{
		if ($this->recorder === null) {
			return;
		}

		$name = $class->getName();
		if (!isset($this->classFiles[$name])) {
			$files = [];
			foreach ([$class, ...array_values($class->getTraits(true))] as $declaring) {
				$file = $declaring->getFileName();
				if ($file !== null) {
					$files[] = $file;
				}
			}

			$this->classFiles[$name] = $files;
		}

		foreach ($this->classFiles[$name] as $file) {
			$this->recorder->record($file);
		}
	}

	private function recordHierarchy(ClassReflection $class): void
	{
		foreach ([$class, ...$class->getParents(), ...array_values($class->getInterfaces())] as $member) {
			$this->recordClass($member);
		}
	}

	/**
	 * @param class-string $builtIn
	 * @return list<ClassReflection>
	 */
	private function catalogsOf(string $builtIn): array
	{
		$catalogs = [];
		foreach ([$builtIn, ...$this->catalogs] as $catalogName) {
			if ($this->reflectionProvider->hasClass($catalogName)) {
				$catalog = $this->reflectionProvider->getClass($catalogName);
				$this->recordClass($catalog);
				$catalogs[] = $catalog;
			}
		}

		return $catalogs;
	}

	/**
	 * @param class-string $builtIn
	 */
	private function catalogMethodDocComment(string $builtIn, string $methodName): ?string
	{
		foreach ($this->catalogsOf($builtIn) as $catalog) {
			if ($catalog->hasNativeMethod($methodName)) {
				return $catalog->getNativeMethod($methodName)->getDocComment();
			}
		}

		return null;
	}

	/**
	 * @param class-string $builtIn
	 * @return list<string>
	 */
	private function catalogDocComments(string $builtIn): array
	{
		$docComments = [];
		foreach ($this->catalogsOf($builtIn) as $catalog) {
			foreach ($catalog->getNativeReflection()->getMethods() as $method) {
				$doc = $method->getDocComment();
				if ($doc !== false) {
					$docComments[] = $doc;
				}
			}
		}

		return $docComments;
	}

	public function getReflectionProvider(): ReflectionProvider
	{
		return $this->reflectionProvider;
	}

	public function ruleCastType(string $ruleIdentifier): ?RuleCastType
	{
		foreach ($this->catalogDocComments(FormRuleTypeCatalog::class) as $doc) {
			if (preg_match(self::RULE_CAST_TAG, $doc, $m) !== 1) {
				continue;
			}

			if ($m[1] !== $ruleIdentifier) {
				continue;
			}

			return new RuleCastType($this->typeStringResolver->resolve($m[2]), $m[3]);
		}

		return null;
	}

	/**
	 * The value a vendor `add*` method of this name produces, whatever receiver overrides it.
	 *
	 * @return Type|null null for a method that is not a vendor value factory
	 */
	public function readTypeForAddMethod(string $methodName): ?Type
	{
		$raw = $this->matchTag($this->catalogDocComment($methodName));

		return $raw !== null ? $this->typeStringResolver->resolve($raw) : null;
	}

	/**
	 * The built-in accepted-value spec of a vendor `add*` method whose control accepts other values than its class
	 * implies (addInteger() and addFloat() build a TextInput).
	 */
	public function writeSpecForAddMethod(string $methodName): ?string
	{
		return $this->matchTagBy($this->catalogDocComment($methodName), self::WRITE_SPEC_TAG);
	}

	/**
	 * The control class a vendor `add*` method registers: the return type `Nette\Forms\Container` declares for it.
	 */
	public function controlClassForAddMethod(string $methodName): ?string
	{
		if (!$this->reflectionProvider->hasClass(self::FORMS_CONTAINER)) {
			return null; // @codeCoverageIgnore nette/forms is a required dependency
		}

		$container = $this->reflectionProvider->getClass(self::FORMS_CONTAINER);
		if (!$container->hasNativeMethod($methodName)) {
			return null;
		}

		return ComponentClassName::of(
			$container->getNativeMethod($methodName)->getVariants()[0]->getReturnType(),
		);
	}

	private function catalogDocComment(string $methodName): ?string
	{
		return $this->catalogMethodDocComment(FormValueTypeCatalog::class, $methodName);
	}

	public function readTypeForClass(string $className): ?Type
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$raw = $this->classTag($this->reflectionProvider->getClass($className));

		return $raw !== null ? $this->typeStringResolver->resolve($raw) : null;
	}

	public function writeTypeForClass(string $className): ?string
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		return $this->classTagBy($this->reflectionProvider->getClass($className), self::WRITE_TAG);
	}

	public function choiceModelForClass(string $className): ?ChoiceModel
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($className);
		$arity = $this->classTagBy($class, self::CHOICE_TAG, 1);
		$keyDomain = $this->classTagBy($class, self::CHOICE_TAG, 2);
		if ($arity === null || $keyDomain === null) {
			return null;
		}

		$openTag = $this->classTagBy($class, self::CHOICE_OPEN_TAG);

		return new ChoiceModel(
			$arity === 'multi',
			$this->typeStringResolver->resolve($keyDomain),
			$openTag !== null ? $this->typeStringResolver->resolve($openTag) : null,
		);
	}

	public function replicatorMetaForAddMethod(string $methodName): ?ReplicatorMeta
	{
		return $this->replicatorMetaFromDoc(
			$this->catalogMethodDocComment(FormReplicatorCatalog::class, $methodName),
			null,
		);
	}

	/**
	 * The replicator an add method declares it creates with the `@orisai-nette-form-replicator` tag in effect on it (the
	 * class the tag names, or the class it declares it returns).
	 */
	public function replicatorMetaForMethod(MethodReflection $method): ?ReplicatorMeta
	{
		$returned = ComponentClassName::of($method->getVariants()[0]->getReturnType());
		$effective = $this->resolve(new ReplicatorTag($this), $method)->getEffective();
		$own = $effective === null ? null : $this->replicatorMetaFromDoc($effective->getDocComment(), $returned);
		if ($own !== null) {
			return $own;
		}

		$byClass = $returned === null ? null : $this->replicatorMetaForClass($returned);

		return $byClass === null ? null : new ReplicatorMeta($byClass->getFactoryArgPosition(), $returned);
	}

	/**
	 * Whether a valid `@orisai-nette-form-replicator` tag in effect on the method declares the replicator it registers.
	 */
	public function declaresReplicator(MethodReflection $method): bool
	{
		$effective = $this->resolve(new ReplicatorTag($this), $method)->getEffective();

		return $effective !== null && $effective->getValue() !== null;
	}

	/**
	 * The replicator a method's `@orisai-nette-form-replicator` tag declares, the class it returns where the tag names
	 * none.
	 */
	public function replicatorMetaWrittenOn(string $docComment, MethodReflection $method): ?ReplicatorMeta
	{
		return $this->replicatorMetaFromDoc(
			$docComment,
			ComponentClassName::of($method->getVariants()[0]->getReturnType()),
		);
	}

	public function replicatorMetaForClass(string $className): ?ReplicatorMeta
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($className);
		foreach ([$class, ...$class->getParents()] as $r) {
			$this->recordClass($r);
			$doc = $r->getResolvedPhpDoc();
			$meta = $doc === null ? null : $this->replicatorMetaFromDoc($doc->getPhpDocString(), $r->getName());
			if ($meta !== null) {
				return $meta;
			}
		}

		return null;
	}

	/**
	 * The replicator behind an instantiated container type: the class or an ancestor carries `@orisai-nette-form-replicator`, or it
	 * descends from a container class declared by a catalog add method.
	 */
	public function replicatorMetaForContainerType(Type $controlType): ?ReplicatorMeta
	{
		foreach ($controlType->getObjectClassNames() as $className) {
			$byClass = $this->replicatorMetaForClass($className);
			if ($byClass !== null) {
				return $byClass;
			}
		}

		foreach ($this->catalogDocComments(FormReplicatorCatalog::class) as $doc) {
			$meta = $this->replicatorMetaFromDoc($doc, null);
			if ($meta === null || $meta->getContainerClass() === null) {
				continue;
			}

			if ((new ObjectType($meta->getContainerClass()))->isSuperTypeOf($controlType)->yes()) {
				return $meta;
			}
		}

		return null;
	}

	private function replicatorMetaFromDoc(?string $docComment, ?string $ownerClass): ?ReplicatorMeta
	{
		if ($docComment === null || preg_match(self::REPLICATOR_TAG, $docComment, $m) !== 1) {
			return null;
		}

		$containerClass = isset($m[2]) ? ltrim($m[2], '\\') : $ownerClass;

		return new ReplicatorMeta((int) $m[1], $containerClass);
	}

	public function wizardMetaForClass(string $className): ?WizardMeta
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($className);
		foreach ([$class, ...$class->getParents()] as $r) {
			$this->recordClass($r);
			$doc = $r->getResolvedPhpDoc();
			$meta = $doc === null ? null : $this->wizardMetaFromDoc($doc->getPhpDocString());
			if ($meta !== null) {
				return $meta;
			}
		}

		return null;
	}

	private function wizardMetaFromDoc(?string $docComment): ?WizardMeta
	{
		if ($docComment === null || preg_match(self::WIZARD_TAG, $docComment, $m) !== 1) {
			return null;
		}

		return new WizardMeta($m[1] ?? self::WIZARD_DEFAULT_STEP_PREFIX);
	}

	public function modifierEffectForMethod(string $className, string $methodName): ?string
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($className);
		if (!$class->hasNativeMethod($methodName)) {
			return null;
		}

		$effective = $this->resolve(new ModifierTag($this), $class->getNativeMethod($methodName))->getEffective();
		$value = $effective === null ? null : $effective->getValue();

		return $value instanceof TextValue ? $value->getText() : null;
	}

	/**
	 * Whether the method is an `@orisai-nette-form-disabler`, which disables (and so omits from getValues()) every descendant of the
	 * container it is called on.
	 */
	public function isFormDisabler(string $className, string $methodName): bool
	{
		if (!$this->reflectionProvider->hasClass($className)) {
			return false;
		}

		$class = $this->reflectionProvider->getClass($className);
		if (!$class->hasNativeMethod($methodName)) {
			return false;
		}

		return $this->resolve(new DisablerTag($this), $class->getNativeMethod($methodName))->getEffective() !== null;
	}

	private function resolve(MethodTag $tag, MethodReflection $method): ResolvedTag
	{
		$declaring = $method->getDeclaringClass();
		if (!$this->tagFiles->mayWrite($declaring, '@orisai-nette-form-')) {
			$this->recordClass($declaring);

			return new ResolvedTag($method, null, []);
		}

		$key = $tag->getName() . ' ' . $declaring->getName() . '::' . $method->getName();
		if (!isset($this->resolved[$key])) {
			$visited = [];
			$resolved = InheritedTags::resolve(
				$tag,
				$method,
				static function (ClassReflection $class) use (&$visited): void {
					$visited[] = $class;
				},
			);
			$this->resolved[$key] = [$resolved, $visited];
		}

		[$resolved, $visited] = $this->resolved[$key];
		foreach ($visited as $class) {
			$this->recordClass($class);
		}

		return $resolved;
	}

	/**
	 * Whether the analysis knows a method of this name by its name, whatever class declares it.
	 */
	public function modelsByName(string $methodName): bool
	{
		return isset(BuiltInModifiers::NAMES[strtolower($methodName)])
			|| $this->catalogMethodDocComment(FormModifierCatalog::class, $methodName) !== null
			|| $this->catalogMethodDocComment(FormReplicatorCatalog::class, $methodName) !== null;
	}

	public function isReadByArgModifier(string $controlClass, string $methodName): bool
	{
		return $this->readByArgTag($controlClass, $methodName) !== null;
	}

	public function readTypeByArg(string $controlClass, string $methodName, ?string $argLiteral): ?Type
	{
		$raw = $this->readByArgTag($controlClass, $methodName);
		if ($raw === null) {
			return null;
		}

		if ($argLiteral === null) {
			return new MixedType();
		}

		$types = $this->readByArgTypes($raw);

		return $types[$argLiteral] ?? $types[self::READ_BY_ARG_DEFAULT] ?? new MixedType();
	}

	/**
	 * @param string $raw the operands of an `@orisai-nette-form-read-by-arg` tag
	 * @return array<string, Type> the read type by argument literal, `*` for any other
	 */
	public function readByArgTypes(string $raw): array
	{
		$raw = rtrim(preg_replace('~\*/\s*$~', '', $raw) ?? $raw);

		$types = [];
		foreach (explode(';', $raw) as $entry) {
			$pair = explode('=', $entry, 2);
			if (count($pair) !== 2) {
				continue;
			}

			$key = trim($pair[0]);
			$literal = $key === self::READ_BY_ARG_DEFAULT ? $key : $this->matchKeyLiteral($key);
			if ($literal !== null && !isset($types[$literal])) {
				$types[$literal] = $this->typeStringResolver->resolve(trim($pair[1]));
			}
		}

		return $types;
	}

	private function readByArgTag(string $controlClass, string $methodName): ?string
	{
		$native = $this->matchTagBy(
			$this->catalogMethodDocComment(FormModifierCatalog::class, $methodName),
			self::READ_BY_ARG_TAG,
		);
		if ($native !== null) {
			return $native;
		}

		if (!$this->reflectionProvider->hasClass($controlClass)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($controlClass);
		if (!$class->hasNativeMethod($methodName)) {
			return null;
		}

		$effective = $this->resolve(new ReadByArgTag($this), $class->getNativeMethod($methodName))->getEffective();

		return $effective === null ? null : $this->matchTagBy($effective->getDocComment(), self::READ_BY_ARG_TAG);
	}

	private function matchKeyLiteral(string $key): ?string
	{
		$pos = strpos($key, '::');
		if ($pos === false) {
			return $key;
		}

		$className = ltrim((string) substr($key, 0, $pos), '\\');
		$constName = (string) substr($key, $pos + 2);
		if (!$this->reflectionProvider->hasClass($className)) {
			return null;
		}

		$class = $this->reflectionProvider->getClass($className);
		if (!$class->hasConstant($constName)) {
			return null;
		}

		$strings = $class->getConstant($constName)->getValueType()->getConstantStrings();

		return count($strings) === 1 ? $strings[0]->getValue() : null;
	}

	/**
	 * Whether a docblock opens the adds tag on a line of its own, not merely naming it in prose.
	 */
	public function declaresAdds(?string $docComment): bool
	{
		return $this->matchAllTagBy($docComment, self::ADDS_TAG) !== [];
	}

	public function getAddsTag(): AddsTag
	{
		return $this->addsTag ??= new AddsTag($this);
	}

	/**
	 * The adds tag in effect on the method: its own, else the one it inherits (InheritedTags).
	 */
	public function resolveAdds(MethodReflection $method): ResolvedTag
	{
		return $this->resolve($this->getAddsTag(), $method);
	}

	/**
	 * The valid adds-tag occurrences in effect on the method; an inherited occurrence valid where written resolved
	 * against the override's parameters by position.
	 *
	 * @return list<FormAddsSpec>
	 */
	public function addsSpecsForMethod(MethodReflection $method): array
	{
		$effective = $this->resolveAdds($method)->getEffective();
		if ($effective === null) {
			return [];
		}

		return $this->analyseAddsTag(
			$effective->getDocComment(),
			$method,
			true,
			$effective->getMethod() === $method ? null : $effective->getMethod(),
		)['specs'];
	}

	/**
	 * Why each rejected occurrence of the given docblock (the one the declaration carries) was rejected.
	 *
	 * @param bool $enforceContainerScope off for a trait method, whose using class the model gates instead
	 * @return list<FormAddsViolation>
	 */
	public function addsViolationsForMethod(
		?string $docComment,
		MethodReflection $method,
		bool $enforceContainerScope = true
	): array
	{
		return $this->analyseAddsTag($docComment, $method, $enforceContainerScope)['violations'];
	}

	/**
	 * Why each occurrence the method inherits, valid where written, does not fit the method.
	 *
	 * @return list<FormAddsViolation>
	 */
	public function inheritedAddsViolationsForMethod(MethodReflection $method): array
	{
		$resolved = $this->resolveAdds($method);
		$effective = $resolved->getEffective();
		if ($resolved->getOwn() !== null || $effective === null) {
			return [];
		}

		return $this->analyseAddsTag($effective->getDocComment(), $method, true, $effective->getMethod())['violations'];
	}

	/**
	 * The valid occurrences of a docblock where it is written.
	 *
	 * @return list<FormAddsSpec>
	 */
	public function addsSpecsWrittenOn(string $docComment, MethodReflection $method): array
	{
		return $this->analyseAddsTag($docComment, $method, !$method->getDeclaringClass()->isTrait())['specs'];
	}

	/**
	 * The whole `@orisai-nette-form-adds` contract of one method in one pass, so an occurrence is never both used and reported.
	 *
	 * @param MethodReflection|null $writtenOn the overridden method the docblock was written on, whose parameter names
	 *     the tag uses; null for the method's own docblock
	 * @return array{specs: list<FormAddsSpec>, violations: list<FormAddsViolation>, valid: list<int>} what the model
	 *     may use, what the rule must report, and the ordinals of the valid occurrences
	 */
	private function analyseAddsTag(
		?string $docComment,
		MethodReflection $method,
		bool $enforceContainerScope,
		?MethodReflection $writtenOn = null
	): array
	{
		$this->recordClass($method->getDeclaringClass());

		if ($docComment === null || strpos($docComment, self::ADDS_TAG_NAME) === false) {
			return ['specs' => [], 'violations' => [], 'valid' => []];
		}

		$occurrences = $this->matchAllTagBy($docComment, self::ADDS_TAG);
		if ($occurrences === []) {
			return ['specs' => [], 'violations' => [], 'valid' => []];
		}

		$validWhereWritten = null;
		if ($writtenOn !== null) {
			$validWhereWritten = $this->analyseAddsTag(
				$docComment,
				$writtenOn,
				!$writtenOn->getDeclaringClass()->isTrait(),
			)['valid'];
		}

		$declaringClass = $method->getDeclaringClass()->getName();
		$origin = $declaringClass . '::' . $method->getName() . '()'
			. ($writtenOn === null ? '' : ' (inherited from ' . $writtenOn->getDeclaringClass()->getName() . '::'
				. $writtenOn->getName() . '())');

		if (
			$enforceContainerScope
			&& !$method->getDeclaringClass()->isInterface()
			&& !(new ObjectType(self::FORMS_CONTAINER))->isSuperTypeOf(new ObjectType($declaringClass))->yes()
		) {
			return [
				'specs' => [],
				'violations' => [
					new FormAddsViolation(
						'orisai.nette.forms.outsideContainer',
						self::ADDS_TAG_NAME . ' is only valid on a method declared on a '
							. self::FORMS_CONTAINER . ' subclass or an interface, and ' . $origin . ' is not declared on one.',
					),
				],
				'valid' => [],
			];
		}

		if ($method->isStatic()) {
			return [
				'specs' => [],
				'violations' => [
					new FormAddsViolation(
						'orisai.nette.forms.staticMethod',
						self::ADDS_TAG_NAME . ' is only valid on a method registering on its own container, and '
							. $origin . ' is static.',
					),
				],
				'valid' => [],
			];
		}

		$variant = $method->getVariants()[0];
		$parameters = $variant->getParameters();

		$indexes = [];
		foreach (($writtenOn ?? $method)->getVariants()[0]->getParameters() as $index => $parameter) {
			if (isset($parameters[$index])) {
				$indexes[$parameter->getName()] = $index;
			}
		}

		$contract = $this->declaredControlContract($variant->getReturnType(), $declaringClass);

		$specs = [];
		$violations = [];
		$seen = [];

		$validOrdinals = [];
		foreach ($occurrences as $ordinal => $occurrence) {
			if ($validWhereWritten !== null && !in_array($ordinal, $validWhereWritten, true)) {
				continue;
			}

			$operands = trim((string) preg_replace('~\*/\s*$~', '', $occurrence));
			if (preg_match(self::ADDS_OPERANDS, $operands, $m) !== 1) {
				$violations[] = new FormAddsViolation(
					'orisai.nette.forms.malformed',
					'Malformed ' . self::ADDS_TAG_NAME . ' tag on ' . $origin
						. '; the grammar is ' . self::ADDS_TAG_NAME . ' $parameterName [FullyQualifiedControlClass].',
				);

				continue;
			}

			$parameterName = $m[1];
			$controlClass = ($m[2] ?? '') !== '' ? ltrim($m[2], '\\') : null;
			$valid = true;

			if (!isset($indexes[$parameterName])) {
				$violations[] = new FormAddsViolation(
					'orisai.nette.forms.unknownParameter',
					self::ADDS_TAG_NAME . ' names $' . $parameterName
						. ', which is not a parameter of ' . $origin . '.',
				);
				$valid = false;
			} elseif (isset($seen[$parameterName])) {
				$violations[] = new FormAddsViolation(
					'orisai.nette.forms.duplicateParameter',
					self::ADDS_TAG_NAME . ' names $' . $parameterName . ' more than once on ' . $origin
						. '; each occurrence must name a distinct parameter.',
				);
				$valid = false;
			}

			$seen[$parameterName] = true;

			foreach ($this->controlClassViolations($controlClass, $contract, $origin) as $violation) {
				$violations[] = $violation;
				$valid = false;
			}

			if ($valid) {
				$validOrdinals[] = $ordinal;
				// The class operand and the declared return type are two sources of one class, filled here so both
				// spellings resolve identically.
				$specs[] = new FormAddsSpec(
					$parameters[$indexes[$parameterName]]->getName(),
					$indexes[$parameterName],
					$controlClass ?? $contract['class'],
				);
			}
		}

		return ['specs' => $specs, 'violations' => $violations, 'valid' => $validOrdinals];
	}

	/**
	 * @param array{class: string|null, forbidsOmission: bool} $contract
	 * @return list<FormAddsViolation>
	 */
	private function controlClassViolations(?string $controlClass, array $contract, string $origin): array
	{
		if ($controlClass === null) {
			if (!$contract['forbidsOmission']) {
				return [];
			}

			return [
				new FormAddsViolation(
					'orisai.nette.forms.missingControlClass',
					self::ADDS_TAG_NAME . ' on ' . $origin . ' names no control class and the declared '
						. 'return type names none either.',
					'The tag has no class to register.',
				),
			];
		}

		if (!$this->reflectionProvider->hasClass($controlClass)) {
			return [
				new FormAddsViolation(
					'orisai.nette.forms.unknownControlClass',
					self::ADDS_TAG_NAME . ' on ' . $origin . ' names control class ' . $controlClass
						. ', which does not exist; write it as a fully qualified name.',
				),
			];
		}

		$this->recordHierarchy($this->reflectionProvider->getClass($controlClass));

		if (!ComponentClassName::isComponent($controlClass)) {
			return [
				new FormAddsViolation(
					'orisai.nette.forms.invalidControlClass',
					self::ADDS_TAG_NAME . ' on ' . $origin . ' names control class ' . $controlClass
						. ', which is not a ' . IComponent::class . ' and cannot be modelled as a form component.',
				),
			];
		}

		$declared = $contract['class'];
		if ($declared !== null && !(new ObjectType($declared))->isSuperTypeOf(new ObjectType($controlClass))->yes()) {
			return [
				new FormAddsViolation(
					'orisai.nette.forms.returnTypeContradiction',
					self::ADDS_TAG_NAME . ' on ' . $origin . ' names control class ' . $controlClass
						. ', which is not a subtype of the declared return type ' . $declared . '.',
				),
			];
		}

		return [];
	}

	/**
	 * What the declared return type contributes to an adds tag; a return of the receiver itself names no control class.
	 *
	 * @return array{class: string|null, forbidsOmission: bool} the control class it names, and whether omitting the
	 *     tag's own class leaves none (a void, null or scalar return; an undeclared one may still be read off the body)
	 */
	private function declaredControlContract(Type $returnType, string $declaringClass): array
	{
		$declared = ComponentClassName::of($returnType);
		$returnsReceiver = $returnType instanceof StaticType
			|| ($declared !== null
				&& (new ObjectType($declared))->isSuperTypeOf(new ObjectType($declaringClass))->yes());
		$class = $returnsReceiver ? null : $declared;

		return [
			'class' => $class,
			'forbidsOmission' => $returnType->isVoid()->yes()
				|| $returnType->isNull()->yes()
				|| $returnType->isScalar()->yes()
				|| ($class === null && $returnType->getObjectClassNames() !== []),
		];
	}

	private function classTag(ClassReflection $reflection): ?string
	{
		return $this->classTagBy($reflection, self::TAG);
	}

	private function classTagBy(ClassReflection $reflection, string $pattern, int $group = 1): ?string
	{
		foreach ([$reflection, ...$reflection->getParents()] as $r) {
			$this->recordClass($r);
			$doc = $r->getResolvedPhpDoc();
			if ($doc === null) {
				continue;
			}

			$raw = $this->matchTagBy($doc->getPhpDocString(), $pattern, $group);
			if ($raw !== null) {
				return $raw;
			}
		}

		return null;
	}

	private function matchTag(?string $docComment): ?string
	{
		return $this->matchTagBy($docComment, self::TAG);
	}

	private function matchTagBy(?string $docComment, string $pattern, int $group = 1): ?string
	{
		if ($docComment === null) {
			return null;
		}

		return preg_match($pattern, $docComment, $m) === 1 ? $m[$group] : null;
	}

	/**
	 * @return list<string> the captured group of every occurrence
	 */
	private function matchAllTagBy(?string $docComment, string $pattern, int $group = 1): array
	{
		if ($docComment === null || preg_match_all($pattern, $docComment, $matches) === 0) {
			return [];
		}

		return $matches[$group];
	}

}
