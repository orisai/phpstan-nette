<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\LatteForms;

use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;
use Nette\Forms\Controls\Checkbox;
use Nette\Forms\Controls\CheckboxList;
use Nette\Forms\Controls\CsrfProtection;
use Nette\Forms\Controls\HiddenField;
use Nette\Forms\Controls\ImageButton;
use Nette\Forms\Controls\RadioList;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Controls\TextInput;
use OriPhpstan\Nette\Latte\Forms\ControlReference;
use OriPhpstan\Nette\LatteForms\ComponentIdentity;
use OriPhpstan\Nette\LatteForms\MacroSuitability;
use PHPStan\Testing\PHPStanTestCase;
use Tests\OriPhpstan\Nette\Toolkit\VersionGroupGate;
use Tests\OriPhpstan\Nette\Unit\LatteForms\Fixtures\Renderer\LabelledButton;
use Tests\OriPhpstan\Nette\Unit\LatteForms\Support\PartLabelledButton;

/**
 * The vendor-semantics table as a pure function of macro kind and component identity, each row read off vendor's
 * compiled output.
 */
final class MacroSuitabilityTest extends PHPStanTestCase
{

	use VersionGroupGate;

	private const CONTROL_MACROS = [
		ControlReference::KIND_INPUT,
		ControlReference::KIND_INPUT_ERROR,
		ControlReference::KIND_LABEL,
		ControlReference::KIND_NAME_ATTR,
	];

	/**
	 * {input}/{inputError}/{label}/n:name each compile into a method Nette\Forms\Container does not declare, so none
	 * can address a container; the container's own macro can.
	 */
	public function testNoControlMacroCanAddressAContainerAndTheContainerMacroCan(): void
	{
		$container = new ComponentIdentity(ComponentIdentity::KIND_CONTAINER, [Container::class]);

		foreach (self::CONTROL_MACROS as $kind) {
			self::assertSame(
				MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL,
				$this->mismatch($kind, $container),
				$kind . ' compiles into a method no container declares',
			);
		}

		self::assertNull($this->mismatch(ControlReference::KIND_CONTAINER, $container));
	}

	/**
	 * A container with no recorded class is still a container: the kind comes from the channel the shape recorded it
	 * in.
	 */
	public function testAClasslessContainerIsStillOutOfReachOfAControlMacro(): void
	{
		self::assertSame(
			MacroSuitability::MISMATCH_CONTAINER_AS_CONTROL,
			$this->mismatch(
				ControlReference::KIND_INPUT,
				new ComponentIdentity(ComponentIdentity::KIND_CONTAINER, null),
			),
		);
	}

	/**
	 * {formContainer} offsets what it is given, and Nette\Forms\Controls\BaseControl is no ArrayAccess, while every
	 * macro rendering a control is right on one.
	 */
	public function testAControlCanBeRenderedButNotScopedInto(): void
	{
		$control = new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [TextInput::class]);

		self::assertSame(
			MacroSuitability::MISMATCH_CONTROL_AS_CONTAINER,
			$this->mismatch(ControlReference::KIND_CONTAINER, $control),
		);

		foreach (self::CONTROL_MACROS as $kind) {
			self::assertNull($this->mismatch($kind, $control), $kind . ' is what a control is for');
		}
	}

	/**
	 * The recorded class is equal to or wider than the runtime one, so only a definite no transfers: a container class,
	 * an interface and no class prove nothing.
	 */
	public function testOnlyAClassDefinitelyUnrelatedToAContainerIsScopedIntoWrongly(): void
	{
		$isOne = new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [Control::class]);
		$maybe = new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [IComponent::class]);
		$unknown = new ComponentIdentity(ComponentIdentity::KIND_CONTROL, null);
		$mixed = new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [TextInput::class, IComponent::class]);

		self::assertNull($this->mismatch(ControlReference::KIND_CONTAINER, $isOne));
		self::assertNull($this->mismatch(ControlReference::KIND_CONTAINER, $maybe));
		self::assertNull($this->mismatch(ControlReference::KIND_CONTAINER, $unknown));
		self::assertNull($this->mismatch(ControlReference::KIND_CONTAINER, $mixed));
	}

	/**
	 * Button::getLabel() and HiddenField::getLabel() return null; Checkbox and the two list controls override it and
	 * are not label-bypassing.
	 */
	public function testTheLabelBypassingControlsAreExactlyTheTwoVendorHierarchies(): void
	{
		foreach ([SubmitButton::class, ImageButton::class, HiddenField::class, CsrfProtection::class] as $class) {
			self::assertSame(
				MacroSuitability::MISMATCH_NO_LABEL,
				$this->mismatch(
					ControlReference::KIND_LABEL,
					new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [$class]),
				),
				$class . ' inherits a getLabel() whose whole body is `return null`',
			);
		}

		foreach ([TextInput::class, Checkbox::class, CheckboxList::class, RadioList::class] as $class) {
			self::assertNull(
				$this->mismatch(
					ControlReference::KIND_LABEL,
					new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [$class]),
				),
				$class . ' renders a label of its own',
			);
		}
	}

	/**
	 * A project button overriding getLabel() renders a label again: the declaring class of getLabel() decides, not
	 * ancestry.
	 */
	public function testAButtonThatOverridesGetLabelIsNeverReported(): void
	{
		self::assertNull(
			$this->mismatch(
				ControlReference::KIND_LABEL,
				new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [LabelledButton::class]),
			),
		);

		self::assertSame(
			MacroSuitability::MISMATCH_NO_LABEL,
			$this->mismatch(
				ControlReference::KIND_LABEL,
				new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [SubmitButton::class]),
			),
			'its own parent, which does not override it, still is',
		);
	}

	/**
	 * A button is a control like any other for every macro rendering one: only the label question has a different
	 * answer.
	 */
	public function testALabellessControlIsOnlyWrongForTheLabelMacro(): void
	{
		$button = new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [SubmitButton::class]);

		self::assertNull($this->mismatch(ControlReference::KIND_INPUT, $button));
		self::assertNull($this->mismatch(ControlReference::KIND_INPUT_ERROR, $button));
		self::assertNull($this->mismatch(ControlReference::KIND_NAME_ATTR, $button));
	}

	/** An n:name on a <label> calls getLabelPart(), which BaseControl answers by getLabel(). */
	public function testANameOnALabelElementAsksForALabel(): void
	{
		$identity = static fn (string $class): ComponentIdentity => new ComponentIdentity(
			ComponentIdentity::KIND_CONTROL,
			[$class],
		);

		foreach ([SubmitButton::class, HiddenField::class] as $class) {
			self::assertSame(
				MacroSuitability::MISMATCH_NO_LABEL,
				$this->mismatch(ControlReference::KIND_NAME_ATTR, $identity($class), true),
				$class,
			);
		}

		foreach ([TextInput::class, Checkbox::class, LabelledButton::class, PartLabelledButton::class] as $class) {
			self::assertNull($this->mismatch(ControlReference::KIND_NAME_ATTR, $identity($class), true), $class);
		}

		self::assertSame(
			MacroSuitability::MISMATCH_NO_LABEL,
			$this->mismatch(ControlReference::KIND_LABEL, $identity(PartLabelledButton::class)),
		);
	}

	/** Two classes joined from two branches: the verdict holds only where it holds for both. */
	public function testAJoinedClassSetIsReportedOnlyWhenEveryMemberBypassesItsLabel(): void
	{
		self::assertSame(
			MacroSuitability::MISMATCH_NO_LABEL,
			$this->mismatch(
				ControlReference::KIND_LABEL,
				new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [SubmitButton::class, HiddenField::class]),
			),
		);

		self::assertNull(
			$this->mismatch(
				ControlReference::KIND_LABEL,
				new ComponentIdentity(ComponentIdentity::KIND_CONTROL, [SubmitButton::class, TextInput::class]),
			),
		);
	}

	/** A class name the reflector cannot place and an empty class set are no evidence that a label is missing. */
	public function testAnUnplaceableOrEmptyClassSetProvesNothing(): void
	{
		foreach ([['Ghost\\NoSuchControl'], [], null] as $classes) {
			self::assertNull(
				$this->mismatch(
					ControlReference::KIND_LABEL,
					new ComponentIdentity(ComponentIdentity::KIND_CONTROL, $classes),
				),
			);
		}
	}

	/**
	 * @param ControlReference::KIND_* $kind
	 */
	private function mismatch(string $kind, ComponentIdentity $identity, bool $ofLabel = false): ?string
	{
		return (new MacroSuitability(self::createReflectionProvider()))->mismatch(
			new ControlReference($kind, 'name', [], 1, false, [], false, [], [], $ofLabel),
			$identity,
		);
	}

}
