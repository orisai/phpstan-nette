<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Controls\Checkbox;

final class CallResultReads extends Control
{

	public bool $flag = false;

	public Form $kept;

	private CallResultReadsFactory $factory;

	public function __construct(CallResultReadsFactory $factory)
	{
		$this->factory = $factory;
		$this->kept = new Form();
	}

	public function reads(): void
	{
		$this->create()['x']->getValue();
		$this->create()['nope']->getValue();
		$this->factory->create()['t']->getValue();
		$this->factory->create()['nope']->getValue();
		CallResultReadsFactory::make()['s']->getValue();
		CallResultReadsFactory::make()['nope']->getValue();
		callResultReadsMake()['f']->getValue();
		callResultReadsMake()['nope']->getValue();
		$this->create()['x']['nope']->getValue();
		$this->maybe()['m']->getValue();
		$this->held()['nope']->getValue();
		$this->create()['w'] = new Checkbox();
		unset($this->create()['x']);
		if (isset($this->maybe()['m'])) {
			$this->create()->getComponent('nope');
		}

		if (isset($this->create()['nope']) || isset($this->maybe()['m'])) {
			return;
		}
	}

	private function create(): Form
	{
		$form = new Form();
		$form->addText('x');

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
