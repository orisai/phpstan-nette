<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Forms\Form;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\RawForm;
use function PHPStan\dumpType;

class MConstructorAddRuleFilledType extends RawForm
{

	public function __construct()
	{
		parent::__construct();

		$this->addText('filled')->addRule(Form::Filled);
		$this->addText('cond')->addCondition(Form::Equal, 'x')->addRule(Form::Filled);
		$this->addText('plain');
	}

}

final class MConstructorAddRuleFilled extends Control
{

	protected function createComponentForm(): MConstructorAddRuleFilledType
	{
		$form = new MConstructorAddRuleFilledType();
		$form->onSuccess[] = [$this, 'process'];

		return $form;
	}

	public function process(MConstructorAddRuleFilledType $form): void
	{
		dumpType($form->getValues()); // => Nette\Utils\ArrayHash{filled: non-empty-string, cond: string, plain: string}
	}

}
