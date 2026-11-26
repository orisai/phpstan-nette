<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;

// Methods handed an open form (a field added under a name from data) by calls on `$this`: a write of a child adds it
// and reads nothing, and an add the method itself certainly made before a read - in a statement of its own, in every
// arm of an if/else or in a private method it calls - proves the name whatever the form held at the call. A read before
// the add, after an add in one branch only and after an unset of the name stays possible. A method that is not private
// is given what its class's calls hand it, open for names they do not hold.
final class HelperParamOwnAdds extends Control
{

	private bool $flag = false;

	private string $type = 'Text';

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->{'add' . $this->type}('dynamic');
		$personal = $form->addContainer('personal');
		$personal->addText('citizenship');
		$this->buildTypeFields($form);
		$this->buildOwnFields($form);
		$this->addLanguageInputs($form->addContainer('texts'));
		$this->readBeforeTheAdd($form);
		$this->addedInOneBranch($form);
		$this->addedWhereTheOtherBranchLeaves($form);
		$this->addedByACallee($form);
		$this->disableInputs($form);
		$this->unsetBetween($form);
		$form->addDynamic('items', function (FormContainer $row): void {
			$this->addLanguageInputs($row, true);
		});

		return $form;
	}

	protected function buildTypeFields(ApplicationForm $form): void
	{
		$form['phone'] = new TextInput();
		$form['phone']->getValue();
		$form['unknown']->getValue();
	}

	private function buildOwnFields(ApplicationForm $form): void
	{
		$form['mobile'] = new TextInput();
		$form['mobile']->getValue();
		$form['personal']['nickname'] = new TextInput();
		unset($form['fax']);
	}

	private function addLanguageInputs(Container $container, bool $multiline = false): void
	{
		if ($multiline) {
			$container->addTextArea('text_cz');
			$container->addTextArea('text_en');
		} else {
			$container->addText('text_cz');
			$container->addText('text_en');
		}

		if ($this->flag) {
			$container['text_cz']->getValue();
		} elseif ($multiline) {
			$container['text_en']->getValue();
		} else {
			$container['text_cz']->getValue();
			$container['text_en']->getValue();
		}
	}

	private function readBeforeTheAdd(ApplicationForm $form): void
	{
		$form['late']->getValue();
		$form->addText('late');
	}

	private function addedInOneBranch(ApplicationForm $form): void
	{
		if ($this->flag) {
			$form->addText('half');
		}

		$form['half']->getValue();
	}

	private function addedWhereTheOtherBranchLeaves(ApplicationForm $form): void
	{
		if ($this->flag) {
			$form->addText('leaving');
		} else {
			return;
		}

		$form['leaving']->getValue();
	}

	private function unsetBetween(ApplicationForm $form): void
	{
		$form->addText('gone');
		if ($this->flag) {
			unset($form['gone']);
		}

		$form['gone']->getValue();
	}

	private function addedByACallee(ApplicationForm $form): void
	{
		$this->addsAlways($form);
		$form['always']->getValue();
		$this->returnsEarly($form);
		$form['early']->getValue();
	}

	private function addsAlways(Container $container): void
	{
		if ($this->flag) {
			$container->addText('always');
		} else {
			$container->addTextArea('always');
		}
	}

	private function returnsEarly(Container $container): void
	{
		if ($this->flag) {
			return;
		}

		$container->addText('early');
	}

	public function disableInputs(ApplicationForm $form): void
	{
		if ($this->flag) {
			$form['personal']['citizenship']->getValue();
		}

		$form['unknown']->getValue();
	}

}
