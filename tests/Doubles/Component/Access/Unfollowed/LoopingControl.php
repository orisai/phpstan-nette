<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\Unfollowed;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use Nette\Forms\Container;
use Nette\Forms\Controls\BaseControl;
use function assert;

final class LoopingControl extends Control
{

	public function handleAdd(): void
	{
		foreach ($this->getComponents() as $component) {
			if ($component instanceof Form) {
				$component->addText('added');
				$first = $component['first'];
				assert($first instanceof Container);
				$first->addText('added');
			}
		}
	}

	public function handleAddInForm(): void
	{
		foreach ($this['form']->getComponents() as $component) {
			if ($component instanceof Container) {
				$component->addText('added');
			}
		}
	}

	public function render(): void
	{
		foreach ($this->getComponents() as $component) {
			if ($component instanceof Container) {
				$this->renderComponents($component);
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
				$component->setRequired(false);
				echo $component->getControl();
			}
		}
	}

	protected function createComponentForm(): Form
	{
		$form = new Form();
		$form->addContainer('first')->addContainer('second')->addText('own');

		return $form;
	}

}
