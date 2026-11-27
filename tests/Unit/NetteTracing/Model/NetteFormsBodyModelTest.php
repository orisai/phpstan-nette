<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\NetteTracing\Model;

use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\TextInput;
use OriPhpstan\Nette\NetteTracing\Model\NetteBodyModels;
use Tests\OriPhpstan\Nette\Toolkit\BaseTestCase;
use function array_keys;

/**
 * What models/NetteFormsBaseControl.php claims of the installed nette/forms (each supported line): a control's
 * constructor creates no child and sets its caption and value, and the control loads the submitted value once attached
 * to a submitted form.
 */
final class NetteFormsBodyModelTest extends BaseTestCase
{

	public function testTheModelledClasses(): void
	{
		self::assertSame(
			['Kdyby\Replicator\Container', BaseControl::class],
			array_keys((new NetteBodyModels())->modelFiles()),
		);
	}

	public function testAControlsConstructorSetsItsCaptionAndValue(): void
	{
		$input = new TextInput('Caption');
		self::assertSame('Caption', $input->getCaption());
		self::assertSame('', $input->getValue());
		self::assertNull($input->getParent());
	}

	public function testAttachedToASubmittedFormTheControlLoadsItsValue(): void
	{
		$form = new SubmittedForm(['name' => 'sent', SubmittedForm::TRACKER => 'form']);
		$form->addComponent(new TextInput(), 'name');
		self::assertSame('sent', $form['name']->getValue());

		$form = new SubmittedForm(null);
		$form->addComponent(new TextInput(), 'name');
		self::assertSame('', $form['name']->getValue());
	}

}
