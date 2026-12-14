<?php declare(strict_types = 1);

namespace OriPhpstan\Nette\Forms\Catalog;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Container as NetteContainer;
use Nette\Forms\Controls\Checkbox;
use Nette\Forms\Controls\ChoiceControl;
use Nette\Forms\Controls\ColorPicker;
use Nette\Forms\Controls\DateTimeControl;
use Nette\Forms\Controls\HiddenField;
use Nette\Forms\Controls\ImageButton;
use Nette\Forms\Controls\MultiChoiceControl;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Controls\TextArea;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Controls\UploadControl;
use Nette\Http\FileUpload;
use OriPhpstan\Nette\Forms\Analyzer\CalleeShapeResolver;
use OriPhpstan\Nette\Forms\Catalog\Stub\ControlAnnotationValueTypeReader;
use OriPhpstan\Nette\Forms\Graph\ContainerRegistrationDetector;
use OriPhpstan\Nette\Forms\Shape\UnknownReason;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\NullType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use function count;

final class NetteEffectiveControlValueTypeResolver
{

	private const REGISTERS_BY_ARGUMENT_ZERO = 'argument_zero';

	private const REGISTERS_ELSEWHERE = 'elsewhere';

	private const REGISTERS_NOTHING = 'nothing';

	private const REGISTERS_UNREADABLE = 'unreadable';

	private const SET_SPEC_LADDER = [
		[TextArea::class, 'text'],
		[Checkbox::class, 'checkbox'],
		[HiddenField::class, 'hidden'],
		[MultiChoiceControl::class, 'multichoice'],
		[ChoiceControl::class, 'choice'],
		[UploadControl::class, 'upload'],
		[DateTimeControl::class, 'datetime'],
		[ColorPicker::class, 'color'],
		[TextInput::class, 'text'],
	];

	private ControlAnnotationValueTypeReader $annotationReader;

	private CalleeShapeResolver $callees;

	private ContainerRegistrationDetector $detector;

	/**
	 * Per declaring method, shared by every file a worker analyses: a hit replays the dependencies the first read
	 * recorded.
	 *
	 * @var array<string, array{0: self::REGISTERS_*, 1: array<string, string>}>
	 */
	private array $registrationMemo = [];

	public function __construct(ControlAnnotationValueTypeReader $annotationReader, CalleeShapeResolver $callees)
	{
		$this->annotationReader = $annotationReader;
		$this->callees = $callees;
		$this->detector = new ContainerRegistrationDetector();
	}

	public function resolve(
		string $methodName,
		Type $receiverType,
		Expr $call,
		Scope $scope,
		bool $trustReceiverReflection = true
	): ControlValueResolution
	{
		if (!(new ObjectType(NetteContainer::class))->isSuperTypeOf($receiverType)->yes()) {
			return new ControlValueResolution(ControlValueResolution::KIND_UNKNOWN_TYPE, null, []);
		}

		// An `@orisai-nette-form-adds` class beats every reading below; only the first occurrence answers, further ones are separate
		// registrations resolved by the summary factory.
		$specs = $trustReceiverReflection ? $this->addsSpecs($methodName, $receiverType, $scope) : [];
		if (isset($specs[0]) && $specs[0]->getControlClass() !== null) {
			return $this->resolveControlType(new ObjectType($specs[0]->getControlClass()));
		}

		// Only a vendor method with a catalog entry is a value factory; addContainer(), addSubmit() and addButton() fall
		// through to the branches below.
		$vendorClass = $this->annotationReader->controlClassForAddMethod($methodName);
		if ($vendorClass !== null) {
			$valueType = $this->annotationReader->readTypeForAddMethod($methodName);
			if ($valueType !== null) {
				return (new ControlValueResolution(
					ControlValueResolution::KIND_VALUE,
					$valueType,
					[],
					$vendorClass,
					false,
					$this->annotationReader->writeSpecForAddMethod($methodName) ?? $this->ladderSetSpec($vendorClass),
				))->withUnvalidatedExtra($this->uploadUnvalidatedExtra($methodName));
			}
		}

		// Without $trustReceiverReflection the receiver may follow a stale same-named outer binding, so only
		// method-name resolutions apply.
		$typeOnlyClass = $trustReceiverReflection
			? $this->typeOnlyClass($scope->getType($call)) ?? $this->bodyReturnedControlClass(
				$methodName,
				$receiverType,
				$scope,
			)
			: null;

		$replicatorMeta = $trustReceiverReflection
			? $this->replicatorMeta($methodName, $typeOnlyClass, $receiverType, $scope)
			: $this->annotationReader->replicatorMetaForAddMethod($methodName);
		if ($replicatorMeta !== null) {
			return new ControlValueResolution(
				ControlValueResolution::KIND_REPLICATOR,
				null,
				[],
				$typeOnlyClass ?? $replicatorMeta->getContainerClass(),
			);
		}

		switch ($methodName) {
			case 'addContainer':
				return new ControlValueResolution(ControlValueResolution::KIND_CONTAINER, null, []);
			case 'addSubmit':
			case 'addImageButton':
			case 'addImage':
			case 'addProtection':
			case 'addReCaptcha':
				return new ControlValueResolution(
					ControlValueResolution::KIND_OMITTED,
					null,
					[],
					$typeOnlyClass ?? ($trustReceiverReflection
						? $this->reflectedControlClass($methodName, $receiverType, $scope)
						: null),
				);
			default:
				if (!$trustReceiverReflection) {
					return new ControlValueResolution(
						ControlValueResolution::KIND_UNKNOWN_TYPE,
						null,
						[UnknownReason::EXTENSION_METHOD],
						null,
					);
				}

				if ($this->returnsNonComponent($methodName, $receiverType, $scope)) {
					return $this->nonComponentReturnResolution($methodName, $receiverType, $scope);
				}

				$controlClass = $typeOnlyClass ?? $this->reflectedControlClass($methodName, $receiverType, $scope);
				$custom = $controlClass !== null ? $this->customControlResolution($controlClass) : null;
				if ($custom !== null) {
					return $custom;
				}

				return new ControlValueResolution(
					ControlValueResolution::KIND_UNKNOWN_TYPE,
					null,
					[UnknownReason::EXTENSION_METHOD],
					$typeOnlyClass,
				);
		}
	}

	/**
	 * The valid `@orisai-nette-form-adds` occurrences of the method the receiver dispatches to, so an override's own tag wins.
	 *
	 * @return list<FormAddsSpec> in docblock order
	 */
	public function addsSpecs(string $methodName, Type $receiverType, Scope $scope): array
	{
		if (!$receiverType->hasMethod($methodName)->yes()) {
			return [];
		}

		return $this->annotationReader->addsSpecsForMethod($receiverType->getMethod($methodName, $scope));
	}

	private function replicatorMeta(
		string $methodName,
		?string $typeOnlyClass,
		Type $receiverType,
		Scope $scope
	): ?ReplicatorMeta
	{
		$byName = $this->annotationReader->replicatorMetaForAddMethod($methodName);
		if ($byName !== null) {
			return $byName;
		}

		$returnClass = $typeOnlyClass ?? $this->reflectedControlClass($methodName, $receiverType, $scope);

		return $returnClass !== null ? $this->annotationReader->replicatorMetaForClass($returnClass) : null;
	}

	/**
	 * What a registration spelling whose declaration returns no component contributes, read off its body: a
	 * component named by argument 0, nothing, or an opened shape.
	 */
	private function nonComponentReturnResolution(
		string $methodName,
		Type $receiverType,
		Scope $scope
	): ControlValueResolution
	{
		$registration = $this->bodyRegistration($methodName, $receiverType, $scope);

		if ($registration === self::REGISTERS_BY_ARGUMENT_ZERO) {
			return new ControlValueResolution(
				ControlValueResolution::KIND_UNKNOWN_TYPE,
				null,
				[UnknownReason::EXTENSION_METHOD],
				null,
			);
		}

		if ($registration === self::REGISTERS_NOTHING) {
			return new ControlValueResolution(ControlValueResolution::KIND_OMITTED, null, []);
		}

		return new ControlValueResolution(
			ControlValueResolution::KIND_OMITTED,
			null,
			[UnknownReason::UNANNOTATED_REGISTRAR],
		);
	}

	/**
	 * @return self::REGISTERS_*
	 */
	private function bodyRegistration(string $methodName, Type $receiverType, Scope $scope): string
	{
		if (!$receiverType->hasMethod($methodName)->yes()) {
			return self::REGISTERS_UNREADABLE;
		}

		$declaringClass = $receiverType->getMethod($methodName, $scope)->getDeclaringClass()->getName();
		$key = $declaringClass . '::' . $methodName;

		$recorder = $this->callees->recorder();
		$memo = $this->registrationMemo[$key] ??= $recorder->capture(
			fn (): string => $this->readRegistrations($declaringClass, $methodName),
		);
		$recorder->replay($memo[1]);

		return $memo[0];
	}

	/**
	 * @return self::REGISTERS_*
	 */
	private function readRegistrations(string $declaringClass, string $methodName): string
	{
		$located = $this->callees->visibleMethodNodeOf($declaringClass, $methodName);
		if ($located === null) {
			return self::REGISTERS_UNREADABLE;
		}

		$registrations = $this->detector->registrations(
			$located[0]->stmts,
			ContainerRegistrationDetector::parameterIndexes($located[0]),
		);

		if ($registrations === []) {
			return self::REGISTERS_NOTHING;
		}

		return ContainerRegistrationDetector::matchesFirstArgumentConvention($registrations)
			? self::REGISTERS_BY_ARGUMENT_ZERO
			: self::REGISTERS_ELSEWHERE;
	}

	private function returnsNonComponent(string $methodName, Type $receiverType, Scope $scope): bool
	{
		if (!$receiverType->hasMethod($methodName)->yes()) {
			return false;
		}

		$returnType = $receiverType->getMethod($methodName, $scope)->getVariants()[0]->getReturnType();

		$objectClasses = $returnType->getObjectClassNames();
		if ($objectClasses !== []) {
			foreach ($objectClasses as $class) {
				if (!(new ObjectType($class))->isInstanceOf(IComponent::class)->no()) {
					return false;
				}
			}

			return true;
		}

		return $returnType->isVoid()->yes()
			|| $returnType->isNull()->yes()
			|| $returnType->isScalar()->yes();
	}

	private function reflectedControlClass(string $methodName, Type $receiverType, Scope $scope): ?string
	{
		if (!$receiverType->hasMethod($methodName)->yes()) {
			return null;
		}

		return $this->typeOnlyClass(
			$receiverType->getMethod($methodName, $scope)->getVariants()[0]->getReturnType(),
		);
	}

	/**
	 * The control class of an `add*` helper whose return type names no class, read off its own body.
	 */
	private function bodyReturnedControlClass(string $methodName, Type $receiverType, Scope $scope): ?string
	{
		if (!$receiverType->hasMethod($methodName)->yes()) {
			return null;
		}

		$method = $receiverType->getMethod($methodName, $scope);
		if ($method->getVariants()[0]->getReturnType()->getObjectClassNames() !== []) {
			return null;
		}

		$declaring = $method->getDeclaringClass()->getName();
		$returned = $this->callees->returnedObjectClass($declaring, $methodName);

		return $returned !== null ? $this->typeOnlyClass(new ObjectType($returned)) : null;
	}

	private function typeOnlyClass(Type $type): ?string
	{
		return ComponentClassName::of($type);
	}

	public function resolveControlType(Type $controlType): ControlValueResolution
	{
		// A replicator is also a Container, so it must be recognised before the plain-container branch.
		$replicatorMeta = $this->annotationReader->replicatorMetaForContainerType($controlType);
		if ($replicatorMeta !== null) {
			return new ControlValueResolution(
				ControlValueResolution::KIND_REPLICATOR,
				null,
				[],
				$this->typeOnlyClass($controlType) ?? $replicatorMeta->getContainerClass(),
			);
		}

		if ((new ObjectType(NetteContainer::class))->isSuperTypeOf($controlType)->yes()) {
			return new ControlValueResolution(ControlValueResolution::KIND_CONTAINER, null, []);
		}

		// Order-sensitive: more specific control bases must precede their parents (TextArea & buttons before TextInput; MultiChoiceControl before ChoiceControl).
		foreach (self::SET_SPEC_LADDER as [$base, $setSpec]) {
			if (!(new ObjectType($base))->isSuperTypeOf($controlType)->yes()) {
				continue;
			}

			$concrete = $this->concreteClassName($controlType, $base);
			$valueType = $this->annotationReader->readTypeForClass($concrete);
			if ($valueType === null) {
				break;
			}

			return new ControlValueResolution(
				ControlValueResolution::KIND_VALUE,
				$valueType,
				[],
				$concrete,
				false,
				$setSpec,
			);
		}

		if (
			(new ObjectType(SubmitButton::class))->isSuperTypeOf($controlType)->yes()
			|| (new ObjectType(ImageButton::class))->isSuperTypeOf($controlType)->yes()
		) {
			return new ControlValueResolution(
				ControlValueResolution::KIND_OMITTED,
				null,
				[],
				$this->typeOnlyClass($controlType),
			);
		}

		$unknownClass = $this->typeOnlyClass($controlType);
		$custom = $unknownClass !== null ? $this->customControlResolution($unknownClass) : null;
		if ($custom !== null) {
			return $custom;
		}

		return new ControlValueResolution(
			ControlValueResolution::KIND_UNKNOWN_TYPE,
			null,
			[],
			$unknownClass,
		);
	}

	private function customControlResolution(string $controlClass): ?ControlValueResolution
	{
		$valueType = $this->annotationReader->readTypeForClass($controlClass);
		if ($valueType === null) {
			return null;
		}

		$writeType = $this->annotationReader->writeTypeForClass($controlClass);

		return new ControlValueResolution(
			ControlValueResolution::KIND_VALUE,
			$valueType,
			[],
			$controlClass,
			false,
			$writeType !== null ? ControlAcceptedTypeResolver::CUSTOM_SPEC_PREFIX . $writeType : null,
		);
	}

	private function uploadUnvalidatedExtra(string $methodName): ?Type
	{
		if ($methodName !== 'addUpload' && $methodName !== 'addMultiUpload') {
			return null;
		}

		// nette/forms 3.1 reads null until a submission loads the control; 3.2+ reads one empty FileUpload unless
		// nullable, which a multi-upload's submission replaces with the list.
		if (!$this->getReflectionProvider()->getClass(UploadControl::class)->hasNativeMethod('setNullable')) {
			return new NullType();
		}

		return $methodName === 'addMultiUpload' ? new ObjectType(FileUpload::class) : null;
	}

	public function getReflectionProvider(): ReflectionProvider
	{
		return $this->annotationReader->getReflectionProvider();
	}

	/**
	 * The write-side spec the control class implies, from the same rung resolveControlType() lands it on.
	 */
	private function ladderSetSpec(string $controlClass): ?string
	{
		$controlType = new ObjectType($controlClass);
		foreach (self::SET_SPEC_LADDER as [$base, $setSpec]) {
			if ((new ObjectType($base))->isSuperTypeOf($controlType)->yes()) {
				return $setSpec;
			}
		}

		return null;
	}

	private function concreteClassName(Type $controlType, string $base): string
	{
		$classes = $controlType->getObjectClassNames();

		return count($classes) === 1 ? $classes[0] : $base;
	}

}
