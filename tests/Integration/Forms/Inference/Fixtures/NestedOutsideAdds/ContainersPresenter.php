<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use Nette\Forms\Container;
use Nette\Forms\Controls\TextInput;

final class ContainersPresenter extends Presenter
{

	public function handleRead(): void
	{
		$this['direct']['in']['added']; // possible
		$this['direct']['in']['nope']; // missing
		$this['direct']['other']['added']; // missing
		$this['deep']['in']['below']['added']; // possible
		$this['deep']['in']['below']['nope']; // missing
		$this['deep']['other']['added']; // missing
		$this['conditional']['in']['added']; // possible
		$this['conditional']['in']['nope']; // missing
		$this['conditional']['other']['added']; // missing
		$this['local']['in']['added']; // possible
		$this['local']['in']['nope']; // missing
		$this['local']['other']['added']; // missing
		$this['localForm']['in']['added']; // possible
		$this['localForm']['in']['nope']; // missing
		$this['localForm']['other']['added']; // missing
		$this['written']['in']['added']; // possible
		$this['written']['in']['nope']; // missing
		$this['written']['other']['added']; // missing
		$this['handed']['in']['added']; // possible
		$this['handed']['in']['nope']; // missing
		$this['handed']['other']['added']; // missing
		$this['getter']['in']['added']; // possible
		$this['getter']['in']['nope']; // missing
		$this['getter']['other']['added']; // missing
		$this['getterForm']['in']['added']; // possible
		$this['getterForm']['in']['nope']; // missing
		$this['getterForm']['other']['added']; // missing
		$this['getterOfGetter']['in']['added']; // possible
		$this['getterOfGetter']['in']['nope']; // missing
		$this['getterOfGetter']['other']['added']; // missing
		$this['joined']['in']['added']; // possible
		$this['joined']['in']['nope']; // missing
		$this['joined']['other']['added']; // missing
		$this['computed']['in']['added']; // possible
		$this['computed']['in']['nope']; // missing
		$this['computed']['other']['added']; // possible
		$this['getterItself']['added']; // possible
		$this['getterItself']['nope']; // missing
	}

	public function handleDirect(string $name): void
	{
		$this['direct']['in']->addText('added');
	}

	public function handleDeep(string $name): void
	{
		$this['deep']['in']['below']->addText('added');
	}

	public function handleConditional(string $name): void
	{
		if ($name !== '') {
			$this['conditional']['in']->addText('added');
		}
	}

	public function handleLocal(string $name): void
	{
		$container = $this['local']['in'];
		$container->addText('added');
	}

	public function handleLocalForm(string $name): void
	{
		$form = $this['localForm'];
		$form['in']->addText('added');
	}

	public function handleWritten(string $name): void
	{
		$this['written']['in']['added'] = new TextInput();
	}

	public function handleHanded(string $name): void
	{
		$this->fill($this['handed']['in']);
	}

	public function handleGetter(string $name): void
	{
		$this->getterContainer()->addText('added');
	}

	public function handleGetterForm(string $name): void
	{
		$this->getterForm()['in']->addText('added');
	}

	public function handleGetterOfGetter(string $name): void
	{
		$this->getterOfGetterContainer()->addText('added');
	}

	public function handleJoined(string $name): void
	{
		$this['joined-in']->addText('added');
	}

	public function handleComputed(string $name): void
	{
		$this['computed'][$name]->addText('added');
	}

	public function handleGetterItself(): void
	{
		$this->getterItself()->addText('added');
	}

	protected function createComponentDirect(): Form
	{
		return $this->form();
	}

	protected function createComponentDeep(): Form
	{
		return $this->form();
	}

	protected function createComponentConditional(): Form
	{
		return $this->form();
	}

	protected function createComponentLocal(): Form
	{
		return $this->form();
	}

	protected function createComponentLocalForm(): Form
	{
		return $this->form();
	}

	protected function createComponentWritten(): Form
	{
		return $this->form();
	}

	protected function createComponentHanded(): Form
	{
		return $this->form();
	}

	protected function createComponentGetter(): Form
	{
		return $this->form();
	}

	protected function createComponentGetterForm(): Form
	{
		return $this->form();
	}

	protected function createComponentGetterOfGetter(): Form
	{
		return $this->form();
	}

	protected function createComponentJoined(): Form
	{
		return $this->form();
	}

	protected function createComponentComputed(): Form
	{
		return $this->form();
	}

	protected function createComponentGetterItself(): Form
	{
		return $this->form();
	}

	private function getterContainer(): Container
	{
		return $this['getter']['in'];
	}

	private function getterForm(): Form
	{
		return $this['getterForm'];
	}

	private function getterItself(): Form
	{
		return $this['getterItself'];
	}

	private function getterOfGetterContainer(): Container
	{
		return $this->getterOfGetterForm()['in'];
	}

	private function getterOfGetterForm(): Form
	{
		return $this['getterOfGetter'];
	}

	private function fill(Container $container): void
	{
		$container->addText('added');
	}

	private function form(): Form
	{
		$form = new Form();
		$form->addContainer('other')->addText('own');
		$in = $form->addContainer('in');
		$in->addText('own');
		$in->addContainer('below')->addText('own');

		return $form;
	}

}
