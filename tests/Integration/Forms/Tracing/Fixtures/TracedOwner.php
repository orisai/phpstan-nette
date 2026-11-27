<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

use Nette\Application\UI\Control;
use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function assert;

final class TracedOwner extends Control
{

	use TracedBuilding;

	private TracedFormFactory $generated;

	private TracedFormSource $source;

	private bool $flag = false;

	public function __construct(TracedFormFactory $generated, TracedFormSource $source)
	{
		$this->generated = $generated;
		$this->source = $source;
	}

	protected function createComponentModifiers(): Form
	{
		$form = new Form();
		$form->addText('required')->setRequired();
		$form->addText('nullable')->setNullable();
		$form->addText('omitted')->setOmitted();
		$form->addText('cast')->addRule(Form::Integer);
		$form->addText('conditional')->addCondition(Form::Filled)->addRule(Form::Integer);
		$form->addSelect('choice', null, ['a' => 'A', 'b' => 'B']);
		$form->addText('written');
		if ($this->flag) {
			$form['written']->setRequired();
		}

		$form->setDefaults(['written' => 5]);
		$form->addSubmit('send')->setValidationScope([$form['required']]);
		$form->onSuccess[] = [$this, 'succeeded'];

		return $form;
	}

	public function succeeded(Form $form): void
	{
		// The handler whose form is asked.
	}

	protected function createComponentStatic(): Form
	{
		return TracedFormMaker::make();
	}

	protected function createComponentTrait(): Form
	{
		return $this->buildInTrait();
	}

	protected function createComponentGenerated(): Form
	{
		return $this->generated->create();
	}

	protected function createComponentDynamic(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
		})->addSubmit('add');

		return $form;
	}

	protected function createComponentHelper(): Form
	{
		$form = new Form();
		$this->addPlain($form, 'first')->setRequired();
		$this->addPlain($form, 'second');

		return $form;
	}

	protected function createComponentMaybeKnown(): Form
	{
		$form = new Form();
		$form->addText('known');
		foreach ($this->source->forms() as $form) {
			$form->addText('looped');
		}

		$form->onSuccess[] = [$this, 'maybeKnownSucceeded'];

		return $form;
	}

	protected function createComponentUnknown(): Form
	{
		foreach ($this->source->forms() as $form) {
			$form->onSuccess[] = [$this, 'unknownSucceeded'];
		}

		return new Form();
	}

	protected function createComponentTagged(): TracedTaggedForm
	{
		$form = new TracedTaggedForm();
		$form->addRows('rows', static function (FormContainer $row): void {
			$row->addText('x');
		});
		$form->addNote('note');
		$form->addNick('nick');
		$form->addPair('one', 'two');

		return $form;
	}

	protected function createComponentOpaque(): ApplicationForm
	{
		$form = $this->source->opaque();
		assert($form instanceof ApplicationForm);

		return $form;
	}

	public function maybeKnownSucceeded(Form $form): void
	{
		// The handler appended to a form that may be an object the trace does not know.
	}

	public function unknownSucceeded(Form $form): void
	{
		// The handler appended only to an object the trace does not know.
	}

	private function addPlain(Form $form, string $name): TextInput
	{
		$control = new TextInput();
		$form[$name] = $control;

		return $control;
	}

}
