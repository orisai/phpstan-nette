<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;
use function assert;
use function random_int;

final class UnattachedParentAccessTracingFixture extends AttachmentBase
{

	use AttachesTrait;
	use AttachesTrait {
		attachViaTrait as private attachUnderAlias;
	}

	/** @var list<IComponent> */
	private array $kept = [];

	/** A1: the component attaches itself in a method of its own, in another file. */
	public function aMethodOfTheComponentAttachesIt(): void
	{
		$control = new AttachingControl();
		$control->attachTo($this);
		$control->getPresenter();
	}

	/** A method of the component that does not attach leaves it detached. */
	public function aMethodOfTheComponentThatDoesNotAttach(): void
	{
		$control = new AttachingControl();
		$control->describe();
		$control->getPresenter();
	}

	/** A4: the condition attached it; the path skipping the arm keeps it attached. */
	public function aConditionThatAttachesIsJoined(): void
	{
		$input = new TextInput();
		if ($this->addComponent($input, 'x') === null) {
			$input->setParent(null);
		}

		$input->getForm();
	}

	public function aStaticHelperInAnotherFileAttaches(): void
	{
		$input = new TextInput();
		AttachmentHelper::attach($this, $input);
		$input->getForm();
	}

	public function aStaticHelperThatOnlyReads(): void
	{
		$input = new TextInput();
		AttachmentHelper::inspect($input);
		$input->getForm();
	}

	public function aTraitMethodAttaches(): void
	{
		$input = new TextInput();
		$this->attachViaTrait($input);
		$input->getForm();
	}

	public function aTraitMethodUnderAnAliasAttaches(): void
	{
		$input = new TextInput();
		$this->attachUnderAlias($input);
		$input->getForm();
	}

	public function aParentMethodAttaches(): void
	{
		$input = new TextInput();
		parent::attachInBase($input);
		$input->getForm();
	}

	protected function configure(IComponent $component): void
	{
		$this->addComponent($component, 'configured');
	}

	public function aDynamicCallMayAttach(string $method): void
	{
		$input = new TextInput();
		$this->$method($input);
		$input->getForm();
	}

	public function aFirstClassCallableIsNotACall(): void
	{
		$input = new TextInput();
		$attach = $this->attachViaTrait(...);
		$input->getForm();
		$attach($input);
	}

	public function aNullsafeDetachMayNotRun(?FormsContainerHolder $holder): void
	{
		$input = new TextInput();
		$this->addComponent($input, 'x');
		$holder?->release($input);
		$input->getForm();
	}

	public function aClosureCapturingByReferenceMayReplaceIt(): void
	{
		$input = new TextInput();
		$replace = function () use (&$input): void {
			$input = $this->other();
		};
		$replace();
		$input->getForm();
	}

	public function aReferenceMayReplaceIt(): void
	{
		$input = new TextInput();
		$alias = &$input;
		$alias = $this->other();
		$input->getForm();
	}

	public function anAliasIsTheSameComponent(): void
	{
		$input = new TextInput();
		$alias = $input;
		$this->addComponent($alias, 'x');
		$input->getForm();
	}

	public function aDetachedAliasIsReported(): void
	{
		$input = new TextInput();
		$alias = $input;
		$alias->getForm();
	}

	public function aFactoryWithOneReturnIsFollowed(): void
	{
		$input = $this->make();
		$input->getForm();
	}

	public function aFactoryWithTwoConstructionsMayReturnEither(bool $flag): void
	{
		$input = $this->makeEither($flag);
		$input->getForm();
	}

	public function aRecursiveHelperIsFollowedOnce(): void
	{
		$input = new TextInput();
		$this->attachAfter($input, 2);
		$input->getForm();
	}

	public function anAttachLaterInALoopMakesItPossible(): void
	{
		$input = new TextInput();
		for ($i = 0; $i < 2; $i++) {
			if ($i > 0) {
				$input->getForm();
			}

			$this->addComponent($input, 'x' . $i);
		}
	}

	public function aCatchMayFollowAnAttach(): void
	{
		$input = new TextInput();
		try {
			$this->addComponent($input, 'x');
			$this->mayThrow();
		} catch (\RuntimeException $e) {
			$input->getForm();
		}
	}

	public function aMatchArmMayAttach(int $kind): void
	{
		$input = new TextInput();
		match ($kind) {
			1 => $this->addComponent($input, 'x'),
			default => null,
		};
		$input->getForm();
	}

	public function aStoredComponentIsOutOfSightAfterACall(): void
	{
		$input = new TextInput();
		$this->kept[] = $input;
		$this->mayThrow();
		$input->getForm();
	}

	public function anOffsetSetAttaches(): void
	{
		$input = new TextInput();
		$this['offset'] = $input;
		$input->getForm();
	}

	private function other(): TextInput
	{
		$other = $this->getComponent('other');
		assert($other instanceof TextInput);

		return $other;
	}

	private function make(): TextInput
	{
		return new TextInput();
	}

	private function makeEither(bool $flag): TextInput
	{
		if ($flag) {
			return new TextInput('a');
		}

		return new TextInput('b');
	}

	private function attachAfter(IComponent $component, int $depth): void
	{
		if ($depth > 0) {
			$this->attachAfter($component, $depth - 1);

			return;
		}

		$this->addComponent($component, 'deep');
	}

	private function mayThrow(): void
	{
		if (random_int(0, 1) === 1) {
			throw new \RuntimeException();
		}
	}

}
