<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Control\BaseFormControl;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\EnumRuleColour;
use Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support\EnumRuleSize;
use function PHPStan\dumpType;

/**
 * nette/forms 3.3: Form::Enum validates that every value is a backing value of the enum, without converting it, so a
 * validated value narrows to the backing values; an empty optional value skips the rule.
 */
final class MFormEnumRuleNarrows33 extends BaseFormControl
{

	public bool $flag = false;

	protected function createComponentEnums(): ApplicationForm
	{
		$form = new ApplicationForm();
		$form->addText('colour')->addRule(Form::Enum, null, EnumRuleColour::class);
		$form->addText('requiredColour')->setRequired()->addRule(Form::Enum, null, EnumRuleColour::class);
		$form->addSelect('size', null, [1 => 'S', 2 => 'L', 3 => 'XL'])->addRule(Form::Enum, null, EnumRuleSize::class);
		$form->addText('textSize')->addRule(Form::Enum, null, EnumRuleSize::class);
		$form->addMultiSelect('colours', null, ['red' => 'R', 'blue' => 'B', 'green' => 'G'])
			->addRule(Form::Enum, null, EnumRuleColour::class);
		$conditional = $form->addText('conditional');
		$conditional->addCondition(Form::Filled)->addRule(Form::Enum, null, EnumRuleColour::class);

		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{colour: string, requiredColour: string, size: 1|2|3|null, textSize: string, colours: list<'blue'|'green'|'red'>, conditional: string}

		$form->onSuccess[] = function (ApplicationForm $form): void {
			dumpType($form->getValues()); // => Nette\Utils\ArrayHash{colour: ''|'blue'|'red', requiredColour: 'blue'|'red', size: 1|2|null, textSize: ''|numeric-string, colours: list<'blue'|'red'>, conditional: string}
		};

		return $form;
	}

}
