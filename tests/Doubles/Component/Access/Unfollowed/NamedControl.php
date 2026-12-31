<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\Unfollowed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use Nette\Forms\Controls\TextInput;
use function assert;

final class NamedControl extends Control
{

	private const OTHER = 'other';

	private const MANY = ['form', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i'];

	public function handleAdd(string $name): void
	{
		$form = $this[$name];
		assert($form instanceof Form);
		$form->addText('added');
		$form['written'] = new TextInput();
		$form['own']->setRequired();
	}

	public function handleTwoLevels(string $name): void
	{
		$form = $this->getComponent($name);
		assert($form instanceof Form);
		$first = $form['first'];
		assert($first instanceof Container);
		$second = $first['second'];
		assert($second instanceof Container);
		$second->addText('added');
	}

	public function handleJoined(string $name): void
	{
		$first = $this[$name . '-first'];
		assert($first instanceof Container);
		$first->addText('added');
	}

	public function handleComputedBelowKnown(string $name): void
	{
		$container = $this['form'][$name];
		assert($container instanceof Container);
		$container->addText('added');
	}

	public function handleKnown(string $name): void
	{
		foreach (['form', self::OTHER] as $one) {
			$form = $this[$one];
			assert($form instanceof Form);
			$form->addText('added');
		}
	}

	public function handleChecked(string $name): void
	{
		if ($name === 'form') {
			$this[$name]->addText('added');
		}
	}

	public function handleMany(): void
	{
		foreach (['form', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i'] as $one) {
			$form = $this[$one];
			assert($form instanceof Form);
			$form->addText('added');
		}
	}

	public function handleCreated(string $name): void
	{
		$form = new Form();
		$form->addContainer($name)->addText('added');
		$row = $form[$name];
		assert($row instanceof Container);
		$row->addText('added');
	}

	public function handleOption(string $name): void
	{
		$list = $this[$name];
		assert($list instanceof OptionList);
		$list->addOption('added');
	}

	public function render(): void
	{
		$this->renderComponents($this['form']);
		foreach ($this->getComponents() as $component) {
			if ($component instanceof Form) {
				$component->onSuccess[] = static function (): void {
				};
				echo $component->getElementPrototype();
			}
		}
	}

	private function renderComponents(Container $container): void
	{
		foreach ($container->getComponents() as $component) {
			if ($component instanceof Container) {
				$this->renderComponents($component);
			} elseif ($component instanceof BaseControl) {
				$component->setOption('rendered', true);
				echo $component->getControl();
			}
		}
	}

	protected function createComponentOther(): Form
	{
		return new Form();
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addText('own');
		$form->addContainer('first')->addContainer('second')->addText('own');

		return $form;
	}

	public function handleManyOfAConstant(): void
	{
		foreach (self::MANY as $one) {
			$form = $this[$one];
			assert($form instanceof Form);
			$form->addText('added');
		}
	}

}
