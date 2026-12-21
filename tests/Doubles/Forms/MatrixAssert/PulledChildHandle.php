<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Forms\MatrixAssert;

use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;

/**
 * A child pulled out of the tracked form into a local — `$probe = $form['a']`, or the
 * `$form->getComponent('a')` spelling of the same runtime lookup. The local holds the tree's child:
 * modifying it adds no name to the form, an add through `$probe->getForm()` does.
 */
final class PulledChildHandle
{

	/**
	 * A leaf control pulled out and only modified. Identical in effect to the chained spelling, so
	 * identical in outcome — closed, and `$form['nope']` reportable.
	 */
	public function aLeafPulledOutAndModifiedStaysClosed(): void
	{
		$form = new AppForm();
		$form->addText('a');
		$probe = $form['a'];
		$probe->setDefaultValue('x');

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * The getComponent() spelling of the same lookup, with the `instanceof` probe the idiom carries
	 * (offsetGet delegates to getComponent, and the probe hands the object nowhere).
	 */
	public function theGetComponentSpellingIsTheSame(): void
	{
		$form = new AppForm();
		$form->addText('a');
		$probe = $form->getComponent('a');
		assert($probe instanceof BaseControl);
		$probe->setDefaultValue('x');

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * `addRule` is an add* name that attaches a validation rule rather than a component.
	 */
	public function aNonRegisteringAddOnTheHandleStaysClosed(): void
	{
		$form = new AppForm();
		$form->addText('a');
		$probe = $form['a'];
		$probe->addRule(Form::FILLED);

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * A container pulled out and given defaults: it keeps its own shape, and the form its other
	 * children.
	 */
	public function aContainerPulledOutOpens(): void
	{
		$form = new AppForm();
		$form->addText('a');
		$form->addContainer('sub');
		$holder = $form['sub'];
		$holder->setDefaults([]);

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  sub: Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer{},
			}
			OUTPUT);
	}

	/**
	 * The handle is handed to a callee; the trace reads the callee, which only disables the control.
	 */
	public function aHandlePassedOnOpens(): void
	{
		$form = new AppForm();
		$form->addText('a');
		$probe = $form['a'];
		$this->tweak($probe);

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * `getForm()` of a child the trace holds returns the form holding it, so `late` is the form's.
	 */
	public function aRegisteringHopThroughTheHandleAddsToTheForm(): void
	{
		$form = new AppForm();
		$form->addText('a');
		$probe = $form['a'];
		$probe->getForm()->addText('late');

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			  late: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * A handle read under a non-literal name, then modified.
	 */
	public function aNonLiteralOffsetOpens(string $name): void
	{
		$form = new AppForm();
		$form->addText('a');
		$probe = $form[$name];
		$probe->setDisabled();

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * The handle assigned inside a call chain rather than in a statement of its own.
	 */
	public function anAssignmentNestedInAChainOpens(): void
	{
		$form = new AppForm();
		$form->addText('a');
		($probe = $form['a'])->setDisabled();

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	/**
	 * A chain on the handle whose RESULT is captured and written to the form's action.
	 */
	public function aCapturedChainResultOpens(): void
	{
		$form = new AppForm();
		$form->addText('a');
		$probe = $form['a'];
		$value = $probe->getValue();
		$form->setAction((string) $value);

		assertComponent($form, <<<'OUTPUT'
			Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm{
			  a: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
			}
			OUTPUT);
	}

	private function tweak(BaseControl $control): void
	{
		$control->setDisabled();
	}

}
