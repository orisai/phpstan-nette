<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Generator;
use Nette\Application\UI\Control;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Controls\TextInput;
use function call_user_func;

final class SoundnessAttachmentFixture extends Control
{

	public function aFirstClassCallableInvokedInPlaceAttaches(): void
	{
		$input = new TextInput();
		$this->attach(...)($input);
		$input->getForm();
	}

	public function aFirstClassCallableInvokedThroughALocalAttaches(): void
	{
		$input = new TextInput();
		$attach = $this->attach(...);
		$attach($input);
		$input->getForm();
	}

	public function aFirstClassCallableCreatedOnlyAttachesNothing(): void
	{
		$input = new TextInput();
		$attach = $this->attach(...);
		$input->getForm();
	}

	public function aFinallyBlockRunsOnTheReturn(): void
	{
		$input = new TextInput();
		try {
			return;
		} finally {
			$input->getForm();
		}
	}

	public function aClosureInALocalAttaches(): void
	{
		$input = new TextInput();
		$attach = function () use ($input): void {
			$this->addComponent($input, 'closure');
		};
		$attach();
		$input->getForm();
	}

	public function callUserFuncAttaches(): void
	{
		$input = new TextInput();
		call_user_func([$this, 'attach'], $input);
		$input->getForm();
	}

	public function aClosureWrittenTwiceMayAttach(bool $flag): void
	{
		$input = new TextInput();
		$attach = function (): void {
		};
		if ($flag) {
			$attach = function () use ($input): void {
				$this->addComponent($input, 'closure');
			};
		}

		$attach();
		$input->getForm();
	}

	public function anElseifConditionMayAttach(bool $flag): void
	{
		$input = new TextInput();
		if ($flag) {
			$input->getForm();
		} elseif ($this->attaches($input)) {
			$input->getForm();
		}

		$input->getForm();
	}

	public function aMatchArmConditionMayAttach(bool $flag): void
	{
		$input = new TextInput();
		$value = match (true) {
			$flag => 1,
			$this->attaches($input) => 2,
			default => 3,
		};
		$input->getForm();
	}

	public function aGeneratorIteratedInPlaceAttaches(): void
	{
		$input = new TextInput();
		foreach ($this->attaching($input) as $_) {
		}

		$input->getForm();
	}

	public function aGeneratorNotIteratedMayAttachLater(): void
	{
		$input = new TextInput();
		$generator = $this->attaching($input);
		$input->getForm();
	}

	public function anOutParameterAttached(): void
	{
		$input = null;
		$this->createAttached($input);
		$input->getForm();
	}

	public function anOutParameterDetached(): void
	{
		$input = null;
		$this->createDetached($input);
		$input->getForm();
	}

	public function anIncludeMayAttach(): void
	{
		$input = new TextInput();
		include __DIR__ . '/included.php';
		$input->getForm();
	}

	public function aCloneOfAHolderHoldsTheComponent(): void
	{
		$holder = new ComponentHolder(new TextInput());
		$clone = clone $holder;
		$this->addComponent($clone->component, 'cloned');
		$holder->component->getForm();
	}

	public function aGotoSkippingAnAttach(): void
	{
		$input = new TextInput();
		$this->jumping($input);
		$input->getForm();
	}

	private function jumping(IComponent $component): void
	{
		goto end;
		$this->addComponent($component, 'skipped');
		end:
	}

	/**
	 * @param-out TextInput $component
	 */
	private function createAttached(?TextInput &$component): void
	{
		$component = new TextInput();
		$this->addComponent($component, 'out');
	}

	/**
	 * @param-out TextInput $component
	 */
	private function createDetached(?TextInput &$component): void
	{
		$component = new TextInput();
	}

	/**
	 * @return Generator<int>
	 */
	private function attaching(IComponent $component): Generator
	{
		$this->addComponent($component, 'generated');

		yield 1;
	}

	private function attaches(IComponent $component): bool
	{
		$this->addComponent($component, 'condition');

		return true;
	}

	private function attach(IComponent $component): void
	{
		$this->addComponent($component, 'attached');
	}

}
