<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts;

use Nette\Application\UI\Control;
use Nette\Forms\Controls\SubmitButton;
use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function assert;
use function PHPStan\dumpType;

final class CmHandlerContextsResolve extends Control
{

	public function build(SubmitButton $other): AppForm
	{
		$form = new AppForm();
		$form->addText('name');
		$form->addSubmit('save')->onClick[] = static function (SubmitButton $button): void {
			dumpType($button->getForm()); // => Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{name: string}
		};
		$form->addSubmit('skip')->onClick[] = static function (SubmitButton $button) use ($other): void {
			$button = $other;
			dumpType($button->getForm()); // => Nette\Forms\Form
		};
		$form->addText('x')->addRule('Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpTypeBailouts\CmHandlerContextsResolve::check');
		$form->addText('y')->addRule(self::checkToo(...));

		return $form;
	}

	public static function check(TextInput $input): bool
	{
		dumpType($input->getForm()->getValues()); // => Nette\Utils\ArrayHash

		return true;
	}

	public static function checkToo(TextInput $input): bool
	{
		dumpType($input->getForm()->getValues()); // => Nette\Utils\ArrayHash

		return true;
	}

	public function nullable(?AppForm $form): void
	{
		if ($form !== null) {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash
		}
	}

	public function untyped(object $form): void
	{
		assert($form instanceof AppForm);
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash
	}

	/** @return mixed */
	private function untypedHolder()
	{
		return null;
	}

	public function untypedReceiver(): void
	{
		$count = 1;
		$holder = $this->untypedHolder();
		$holder->onSuccess[] = static function (AppForm $form) use ($count): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash
		};
	}

	public function anonymous(): Control
	{
		return new class extends Control {

			public function handle(SubmitButton $button): void
			{
				dumpType($button->getForm()); // => Nette\Forms\Form
				$form = new AppForm();
				dumpType($form->getValues()); // => Nette\Utils\ArrayHash
			}

			public function param(AppForm $form): void
			{
				dumpType($form->getValues()); // => Nette\Utils\ArrayHash
			}

		};
	}

}
