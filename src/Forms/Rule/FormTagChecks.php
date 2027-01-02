<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Rule;

use Nette\ComponentModel\IContainer;
use Nette\Forms\Container;
use Nette\Forms\Control;
use OriPhpstan\Nette\Configuration\ConfigurationGuard;
use OriPhpstan\Nette\Forms\Catalog\Stub\ChoiceOpenTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\ChoiceTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Catalog\Stub\DisablerTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\FormTagViolations;
use OriPhpstan\Nette\Forms\Catalog\Stub\ModifierTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\ReadByArgTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\ReadTypeTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\ReplicatorTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\WizardTag;
use OriPhpstan\Nette\Forms\Catalog\Stub\WriteTypeTag;
use OriPhpstan\Nette\Support\Tag\TagChecks;
use OriPhpstan\Nette\Support\Tag\TagOperands;
use OriPhpstan\Trace\Hierarchy\Finality;
use OriPhpstan\Trace\Support\PackageTag;
use OriPhpstan\Trace\Support\TagDefinition;
use OriPhpstan\Trace\Support\TagViolation;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ExtendedMethodReflection;
use function in_array;

/**
 * The tags of the forms area. What an adds tag of analysed code says is checked by FormAddsAnnotationRule, a type or
 * choice tag on a class by FormTypeTagRule.
 */
final class FormTagChecks implements TagChecks
{

	private const OnControl = 'it is read on a control class and an interface, not on a member or a function';

	private const InCatalog = 'it is read on a method of a catalog listed in forms.catalogs';

	private const NotInCatalog = 'it is not read in a catalog';

	private const TypeTags = [ReadTypeTag::Name, WriteTypeTag::Name, ChoiceOpenTag::Name];

	private bool $enabled;

	private ControlAnnotationValueTypeReader $reader;

	private FormTagViolations $violations;

	private Finality $finality;

	public function __construct(
		ConfigurationGuard $guard,
		bool $enabled,
		ControlAnnotationValueTypeReader $reader,
		Finality $finality
	)
	{
		$guard->validate();
		$this->enabled = $enabled;
		$this->reader = $reader;
		$this->violations = new FormTagViolations($reader);
		$this->finality = $finality;
	}

	public function getTags(): array
	{
		$class = PackageTag::OnClass;
		$method = PackageTag::OnMethod;

		return [
			$this->tag(ReadTypeTag::Name, $class | $method, self::OnControl),
			$this->tag(WriteTypeTag::Name, $class, self::OnControl),
			$this->tag(ChoiceTag::Name, $class, self::OnControl),
			$this->tag(ChoiceOpenTag::Name, $class, self::OnControl),
			$this->tag(
				ControlAnnotationValueTypeReader::ADDS_TAG_NAME,
				$method,
				'it is read on a method',
				PackageTag::Inherited,
				true,
			),
			$this->tag(ModifierTag::Name, $method, 'it is read on a method of a control'),
			$this->tag(ReadByArgTag::Name, $method, 'it is read on a method of a control or a catalog'),
			$this->tag(DisablerTag::Name, $method, 'it is read on a method of a container'),
			$this->tag(
				ReplicatorTag::Name,
				$class | $method,
				'it is read on a container class and on an add method',
			),
			$this->tag(WizardTag::Name, $class, 'it is read on a class'),
			$this->tag(FormTagViolations::RuleCast, $method, self::InCatalog, PackageTag::NotInherited),
			$this->tag(FormTagViolations::WriteSpec, $method, self::InCatalog, PackageTag::NotInherited),
		];
	}

	/**
	 * @param PackageTag::Inherited|PackageTag::NotInherited $inheritance
	 */
	private function tag(
		string $name,
		int $targets,
		string $readOn,
		string $inheritance = PackageTag::Inherited,
		bool $repeatable = false
	): PackageTag
	{
		return new TagDefinition(
			$name,
			$targets,
			$inheritance,
			$readOn,
			'orisai.nette.forms',
			$repeatable,
			$this->enabled,
		);
	}

	public function classMisplacement(
		string $tag,
		string $docComment,
		ClassReflection $class,
		?Scope $scope
	): ?string
	{
		if ($class->isInterface()) {
			return null;
		}

		if ($tag === WizardTag::Name) {
			return $this->wizardMisplacement($docComment, $class, $scope);
		}

		return $tag === ReplicatorTag::Name
			? self::notA(Container::class, $class)
			: $this->reader->typeTagMisplacement($tag, $class);
	}

	private function wizardMisplacement(string $docComment, ClassReflection $class, ?Scope $scope): ?string
	{
		$step = WizardTag::stepPrefix($docComment) . '1';
		if ($class->isAbstract() || $class->hasMethod($step)) {
			return null;
		}

		$file = $scope === null ? $class->getFileName() : $scope->getFile();

		return $class->isFinalByKeyword() || $this->finality->ofClass($class, $file, $scope)->isFinal()
			? $class->getDisplayName() . ' has no method ' . $step . '() creating the first step'
			: null;
	}

	public function methodMisplacement(
		string $tag,
		string $docComment,
		ClassReflection $class,
		ExtendedMethodReflection $method
	): ?string
	{
		if ($this->reader->isCatalog($class)) {
			return $this->catalogMisplacement($tag, $docComment, $class, $method);
		}

		$inCatalog = $this->reader->isReadInCatalog($class);
		if ($tag === ReadTypeTag::Name) {
			return $inCatalog
				? null
				: 'it is read on a control class, an interface and a method of a catalog listed in forms.catalogs, and'
					. ' this is another method';
		}

		if ($tag === FormTagViolations::RuleCast || $tag === FormTagViolations::WriteSpec) {
			return $inCatalog ? null : self::InCatalog . ', and this is another method';
		}

		if ($class->isInterface()) {
			return null;
		}

		if ($tag === ModifierTag::Name || $tag === ReadByArgTag::Name) {
			return self::notA(Control::class, $class);
		}

		if ($tag === DisablerTag::Name) {
			return self::notA(IContainer::class, $class);
		}

		return $tag === ReplicatorTag::Name ? self::notA(Container::class, $class) : null;
	}

	private function catalogMisplacement(
		string $tag,
		string $docComment,
		ClassReflection $class,
		ExtendedMethodReflection $method
	): ?string
	{
		if (in_array($tag, [ReadByArgTag::Name, ReplicatorTag::Name, FormTagViolations::RuleCast], true)) {
			return null;
		}

		if ($tag !== ReadTypeTag::Name && $tag !== FormTagViolations::WriteSpec) {
			return self::NotInCatalog;
		}

		if (
			$this->reader->isConfiguredCatalog($class)
			&& $this->reader->controlClassForAddMethod($method->getName()) === null
		) {
			return Container::class . ' declares no method ' . $method->getName() . '() adding a component';
		}

		return $tag === FormTagViolations::WriteSpec && TagOperands::first(ReadTypeTag::Name, $docComment) === null
			? $class->getDisplayName() . '::' . $method->getName() . '() has no ' . ReadTypeTag::Name
			: null;
	}

	public function classViolations(string $tag, string $docComment, ClassReflection $class, bool $inStub): array
	{
		if ($tag === ReplicatorTag::Name) {
			return $this->violations->ofReplicatorClass($docComment, $class);
		}

		if (!$inStub) {
			return [];
		}

		$origin = $class->getName();
		$message = null;
		if ($tag === ChoiceTag::Name) {
			$message = $this->reader->choiceViolation($docComment, $origin);
		} elseif (in_array($tag, self::TypeTags, true)) {
			$message = $this->reader->typeTagViolation($tag, $docComment, $origin);
		}

		return $message === null ? [] : [new TagViolation('orisai.nette.forms.malformed', $message)];
	}

	public function methodViolations(
		string $tag,
		string $docComment,
		ClassReflection $class,
		ExtendedMethodReflection $method,
		bool $inStub
	): array
	{
		if ($tag === ReadTypeTag::Name) {
			$message = $this->reader->typeTagViolation(
				$tag,
				$docComment,
				$class->getName() . '::' . $method->getName() . '()',
			);

			return $message === null ? [] : [new TagViolation('orisai.nette.forms.malformed', $message)];
		}

		if ($tag !== ControlAnnotationValueTypeReader::ADDS_TAG_NAME) {
			return $this->violations->ofMethod($tag, $docComment, $method, $this->reader->isReadInCatalog($class));
		}

		$violations = [];
		foreach ($inStub ? $this->reader->addsViolationsForMethod($docComment, $method) : [] as $violation) {
			$violations[] = new TagViolation(
				$violation->getIdentifier(),
				$violation->getMessage(),
				$violation->getTip(),
			);
		}

		return $violations;
	}

	/**
	 * @param class-string $type
	 */
	private static function notA(string $type, ClassReflection $class): ?string
	{
		return $class->is($type) ? null : $class->getDisplayName() . ' is no ' . $type;
	}

}
