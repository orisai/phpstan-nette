<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Forms\Container;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function PHPStan\dumpType;

// A read the trace has no form for, or an open one without the name, is the class of the add that certainly made the
// name exist on the read's receiver before it (the join where branches add different classes): a method handed a
// container by code the trace does not read, a replicator's row factory, a helper the rows are handed to. Without such
// an add it stays any component.

final class MCertainAddTypesUnestablishedRead extends BaseFormControl
{

	private bool $multiline = false;

	protected function createComponentForm(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addDynamic('cars', function (FormContainer $container) use ($form): void {
			$container->addSelect('brand', null, ['a' => 'A']);
			$container->addSelect('type')
				->addConditionOn($container['brand'], $form::NotEqual, '');
			dumpType($container['brand']); // => Nette\Forms\Controls\SelectBox
			$this->addLanguageInputs($container);
		});

		return $form;
	}

	public function addToFormContainer(Container $container, bool $flag): void
	{
		dumpType($container['group_action']); // => Nette\ComponentModel\IComponent
		$container->addSelect('group_action', '', []);
		dumpType($container['group_action']); // => Nette\Forms\Controls\SelectBox
		dumpType($container->getComponent('group_action')); // => Nette\Forms\Controls\SelectBox
		dumpType($container->getComponent('group_action', false)); // => Nette\Forms\Controls\SelectBox|null
		dumpType($container['other']); // => Nette\ComponentModel\IComponent
		if ($flag) {
			dumpType($container['group_action']); // => Nette\Forms\Controls\SelectBox
		}
	}

	public function elsewhere(Container $container, Container $other): void
	{
		$other->addText('note');
		dumpType($container['note']); // => Nette\ComponentModel\IComponent
	}

	private function addLanguageInputs(Container $container): void
	{
		if ($this->multiline) {
			$container->addTextArea('text_cz');
		} else {
			$container->addText('text_cz');
		}

		dumpType($container['text_cz']); // => Nette\Forms\Controls\TextArea|Nette\Forms\Controls\TextInput
	}

}
