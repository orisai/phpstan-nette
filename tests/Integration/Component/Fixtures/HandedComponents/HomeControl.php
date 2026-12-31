<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Component\Fixtures\HandedComponents;

use LogicException;
use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\ComponentModel\IComponent;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;
use function assert;

final class HomeControl extends Control
{

	use Adding;

	private ?Form $stored = null;

	public function render(string $name): void
	{
		$form = $this[$name];
		assert($form instanceof Form);
		$this->fill($form);
		$this->fill($this['form']);
		$this->fillShared($form);
		$this->pass($form);
		Helper::fill($form);
		(new Helper())->read($form);
		$this->attach($form);
	}

	public function handleGetter(string $name): void
	{
		$this->one($name)->addText('got'); // HomeControl unnamed
		$this->nested($name)->addText('got'); // HomeControl unnamed
		$this->either($name)->addText('got'); // HomeControl unnamed
		$this->fill($this->one($name));
		$this->form()->addText('got');
		$this->created()->addText('got');
		$this->stored()->addText('got');
		$this->first()->addText('got'); // HomeControl each
		$this->one($name)->getComponents();
	}

	public function handleEach(): void
	{
		foreach ($this->getComponents() as $component) {
			if ($component instanceof Form) {
				$this->fillEach($component);
			}

			$this->show($component);
		}
	}

	public function handleScope(string $name): void
	{
		$this->open($this[$name]); // HomeControl outside
	}

	private function fill(Form $form): void
	{
		$form->addText('filled'); // fill() handed unnamed by handleGetter(), render()
		$form['in']->addText('filled'); // fill() handed unnamed by handleGetter(), render()
	}

	private function pass(Form $form): void
	{
		$this->passed($form);
	}

	private function passed(Form $form): void
	{
		$form['written'] = new TextInput(); // passed() handed unnamed by render()
	}

	private function attach(Form $form): void
	{
		$form->addComponent(new TextInput(), 'attached'); // attach() handed unnamed by render()
	}

	private function fillEach(Form $form): void
	{
		$form->addText('each'); // fillEach() handed each by handleEach()
	}

	private function show(IComponent $component): void
	{
		echo $component->getName();
	}

	private function open(OtherControl $other): void
	{
		$other['form']->addText('opened');
	}

	private function one(string $name): Form
	{
		$form = $this[$name];
		assert($form instanceof Form);

		return $form;
	}

	private function nested(string $name): Container
	{
		return $this->one($name)['in'];
	}

	private function either(string $name): Form
	{
		return $name === '' ? $this['form'] : $this->getComponent($name)->setTranslator(null);
	}

	private function first(): Form
	{
		foreach ($this->getComponents() as $component) {
			if ($component instanceof Form) {
				return $component;
			}
		}

		throw new LogicException();
	}

	private function form(): Form
	{
		return $this['form'];
	}

	private function created(): Form
	{
		return new Form();
	}

	private function stored(): Form
	{
		return $this->stored ??= new Form();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addContainer('in');

		return $form;
	}

}
