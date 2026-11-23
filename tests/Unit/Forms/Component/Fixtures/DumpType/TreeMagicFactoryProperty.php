<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType;

use Nette\Application\UI\Control;
use Nette\Application\UI\Presenter;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\ApplicationForm;
use function PHPStan\dumpType;

final class MagicFactoryFormFactory
{

	public function createForApp(): ApplicationForm
	{
		return new ApplicationForm();
	}

}

/**
 * @property-read MagicFactoryFormFactory $formFactory
 */
abstract class MagicFactoryBaseControl extends Control
{

	private MagicFactoryFormFactory $formFactory;

	public function __construct(MagicFactoryFormFactory $formFactory)
	{
		$this->formFactory = $formFactory;
	}

	public function getFormFactory(): MagicFactoryFormFactory
	{
		return $this->formFactory;
	}

}

final class MagicFactoryWidget extends MagicFactoryBaseControl
{

	protected function createComponentForm(): ApplicationForm
	{
		$form = $this->formFactory->createForApp();
		$form->addText('field0')->setRequired()->addCondition($form::Filled)->toggle('box0');
		$form->addText('field1')->setRequired()->addCondition($form::Filled)->toggle('box1');
		$form->addText('field2')->setRequired()->addCondition($form::Filled)->toggle('box2');
		$form->addText('field3')->setRequired()->addCondition($form::Filled)->toggle('box3');
		$form->addText('field4')->setRequired()->addCondition($form::Filled)->toggle('box4');
		$form->addText('field5')->setRequired()->addCondition($form::Filled)->toggle('box5');
		$form->addText('field6')->setRequired()->addCondition($form::Filled)->toggle('box6');
		$form->addText('field7')->setRequired()->addCondition($form::Filled)->toggle('box7');
		$form->addText('field8')->setRequired()->addCondition($form::Filled)->toggle('box8');
		$form->addText('field9')->setRequired()->addCondition($form::Filled)->toggle('box9');
		$form->addText('field10')->setRequired()->addCondition($form::Filled)->toggle('box10');
		$form->addText('field11')->setRequired()->addCondition($form::Filled)->toggle('box11');
		$form->addText('field12')->setRequired()->addCondition($form::Filled)->toggle('box12');
		$form->addText('field13')->setRequired()->addCondition($form::Filled)->toggle('box13');
		$form->addText('field14')->setRequired()->addCondition($form::Filled)->toggle('box14');
		$form->addText('field15')->setRequired()->addCondition($form::Filled)->toggle('box15');
		$form->addText('field16')->setRequired()->addCondition($form::Filled)->toggle('box16');
		$form->addText('field17')->setRequired()->addCondition($form::Filled)->toggle('box17');
		$form->addText('field18')->setRequired()->addCondition($form::Filled)->toggle('box18');
		$form->addText('field19')->setRequired()->addCondition($form::Filled)->toggle('box19');
		$form->addText('field20')->setRequired()->addCondition($form::Filled)->toggle('box20');
		$form->addText('field21')->setRequired()->addCondition($form::Filled)->toggle('box21');
		$form->addText('field22')->setRequired()->addCondition($form::Filled)->toggle('box22');
		$form->addText('field23')->setRequired()->addCondition($form::Filled)->toggle('box23');
		$form->addText('field24')->setRequired()->addCondition($form::Filled)->toggle('box24');
		$form->addText('field25')->setRequired()->addCondition($form::Filled)->toggle('box25');
		$form->addText('field26')->setRequired()->addCondition($form::Filled)->toggle('box26');
		$form->addText('field27')->setRequired()->addCondition($form::Filled)->toggle('box27');
		$form->addText('field28')->setRequired()->addCondition($form::Filled)->toggle('box28');
		$form->addText('field29')->setRequired()->addCondition($form::Filled)->toggle('box29');
		$form->addText('field30')->setRequired()->addCondition($form::Filled)->toggle('box30');
		$form->addText('field31')->setRequired()->addCondition($form::Filled)->toggle('box31');
		$form->addText('field32')->setRequired()->addCondition($form::Filled)->toggle('box32');
		$form->addText('field33')->setRequired()->addCondition($form::Filled)->toggle('box33');
		$form->addText('field34')->setRequired()->addCondition($form::Filled)->toggle('box34');
		$form->addText('field35')->setRequired()->addCondition($form::Filled)->toggle('box35');
		$form->addText('field36')->setRequired()->addCondition($form::Filled)->toggle('box36');
		$form->addText('field37')->setRequired()->addCondition($form::Filled)->toggle('box37');
		$form->addText('field38')->setRequired()->addCondition($form::Filled)->toggle('box38');
		$form->addText('field39')->setRequired()->addCondition($form::Filled)->toggle('box39');
		$form->addSelect('kind');

		return $form;
	}

}

interface MagicFactoryWidgetFactory
{

	public function create(): MagicFactoryWidget;

}

final class TreeMagicFactoryProperty extends Presenter
{

	private MagicFactoryWidgetFactory $widgetFactory;

	public function __construct(MagicFactoryWidgetFactory $widgetFactory)
	{
		parent::__construct();
		$this->widgetFactory = $widgetFactory;
	}

	protected function createComponentWidget(): Control
	{
		return $this->widgetFactory->create();
	}

	public function read(): void
	{
		dumpType($this['widget']['form']['kind']); // => Nette\Forms\Controls\SelectBox
	}

}
