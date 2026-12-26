<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\NativeTypes;

/**
 * The form and the values a handler gets have what the registration proves as their type only.
 */
final class HandlerFormSpawnTest extends NativeTypesSpawnTestCase
{

	public function testTypes(): void
	{
		$this->assertTracedTypeIsNotNative(
			<<<'PHP'
<?php declare(strict_types = 1);

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\SubmitButton;

final class Code extends Control
{

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('name');
		$form->addSubmit('send')->onClick[] = function (SubmitButton $button): void {
			$button->getForm()->reset();
		};
		$form->onSuccess[] = static function (Form $sent, array $values): void {
			$values['name'];
		};

		return $form;
	}

}

PHP,
			[
				'$button->getForm()' => 'Nette\Application\UI\Form{name: string}',
				'$values' => 'array{name: string}',
			],
		);
	}

}
