<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Type;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\CallResultOffsetFactory;
use function PHPStan\Testing\assertType;

final class CallResultOffset extends Control
{

	public bool $flag = false;

	public Form $kept;

	private CallResultOffsetFactory $factory;

	public function __construct(CallResultOffsetFactory $factory)
	{
		$this->factory = $factory;
		$this->kept = new Form();
	}

	public function reads(): void
	{
		assertType('Nette\Forms\Controls\TextInput', $this->create()['x']);
		assertType('Nette\Forms\Controls\TextInput', $this->factory->create()['t']);
		assertType('Nette\Forms\Controls\Checkbox', CallResultOffsetFactory::make()['s']);
		assertType('Nette\Forms\Controls\TextInput', $this->getComponent('f')['y']);
		assertType('Nette\Forms\Controls\TextInput', $this->factory->create()['c']['n']);
		assertType('string', $this->create()->getValues()['x']);
		assertType('array{x: string}', $this->create()->getUntrustedValues('array'));
		assertType('*ERROR*', $this->create()['missing']);
		assertType('Nette\Forms\Controls\Checkbox|Nette\Forms\Controls\TextInput', $this->either()['x']);
		assertType('Nette\Forms\Controls\TextInput', $this->maybe()['m']);
		assertType('Nette\ComponentModel\IComponent', $this->held()['x']);
		for ($i = 0; $i < 2; $i++) {
			assertType('Nette\Forms\Controls\TextInput', $this->create()['x']);
		}
	}

	private function create(): Form
	{
		$form = new Form();
		$form->addText('x');

		return $form;
	}

	protected function createComponentF(): Form
	{
		$form = new Form();
		$form->addText('y');

		return $form;
	}

	private function either(): Form
	{
		$form = new Form();
		if ($this->flag) {
			$form->addText('x');
		} else {
			$form->addCheckbox('x');
		}

		return $form;
	}

	private function maybe(): Form
	{
		$form = new Form();
		if ($this->flag) {
			$form->addText('m');
		}

		return $form;
	}

	private function held(): Form
	{
		return $this->kept;
	}

}
