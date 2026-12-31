<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class NamesPresenter extends Presenter
{

	private const NAMED = 'named';

	public function renderDefault(): void
	{
		$this['first']['looped']; // possible
		$this['second']['looped']; // possible
		$this['third']['looped']; // missing, traced possible
		$this['first']['local']; // possible
		$this['second']['local']; // possible
		$this['third']['local']; // missing, traced possible
		$this['first']['keyed']; // possible
		$this['second']['keyed']; // possible
		$this['third']['keyed']; // missing, traced possible
		$this['first']['chosen']; // possible
		$this['second']['chosen']; // possible
		$this['third']['chosen']; // missing, traced possible
		$this['first']['branched']; // possible
		$this['second']['branched']; // possible
		$this['third']['branched']; // missing, traced possible
		$this['first']['concatenated']; // possible
		$this['second']['concatenated']; // possible
		$this['third']['concatenated']; // missing, traced possible
		$this['named']['constant']; // possible
		$this['plain']['constant']; // missing, traced possible
		$this['named']['otherConstant']; // possible
		$this['plain']['otherConstant']; // missing, traced possible
		$this['first']['listed']; // possible
		$this['second']['listed']; // possible
		$this['third']['listed']; // missing, traced possible
		$this['first']['counted']; // possible
		$this['second']['counted']; // possible
		$this['third']['counted']; // missing, traced possible
		$this['first']['handed']; // possible
		$this['second']['handed']; // possible
		$this['third']['handed']; // missing, traced possible
		$this['first']['given']; // possible
		$this['second']['given']; // possible
		$this['third']['given']; // missing, traced possible
		$this['first']['in']['below']; // possible
		$this['named']['nope']; // missing
		$this['named']['in']['constant']; // missing
		$this['first']['nope']; // missing
	}

	public function handleLoop(string $name): void
	{
		foreach (['first', 'second'] as $one) {
			$this[$one]->addText('looped');
		}
	}

	public function handleLocal(string $name): void
	{
		$names = ['first', 'second'];
		foreach ($names as $one) {
			$this[$one]->addText('local');
		}
	}

	public function handleKeys(string $name): void
	{
		foreach (['first' => 1, 'second' => 2] as $one => $count) {
			$this->getComponent($one)->addText('keyed');
		}
	}

	public function handleTernary(string $name): void
	{
		$one = $name === '' ? 'first' : 'second';
		$this[$one]->addText('chosen');
	}

	public function handleBranches(string $name): void
	{
		$one = $name === '' ? 'first' : 'second';

		$this[$one]->addText('branched');
	}

	public function handleJoined(string $name): void
	{
		$part = $name === '' ? 'fir' : 'seco';
		$this[$part . ($name === '' ? 'st' : 'nd')]->addText('concatenated');
	}

	public function handleConstant(string $name): void
	{
		$this[self::NAMED]->addText('constant');
	}

	public function handleOtherConstant(string $name): void
	{
		$this[ComponentNames::NAMED]->addText('otherConstant');
	}

	public function handleConstants(string $name): void
	{
		foreach (ComponentNames::BOTH as $one) {
			$this[$one]->addText('listed');
		}
	}

	public function handleConstantKeys(string $name): void
	{
		foreach (ComponentNames::COUNTS as $one => $count) {
			$this[$one]->addText('counted');
		}
	}

	public function handleHandedOver(string $name): void
	{
		foreach (['first', 'second'] as $one) {
			$this->fill($this[$one]);
		}
	}

	public function handleGetter(string $name): void
	{
		$this->either($name)->addText('given');
	}

	public function handleBelow(string $name): void
	{
		foreach (['first', 'second'] as $one) {
			$this[$one]['in']->addText('below');
		}
	}

	private function fill(Form $form): void
	{
		$form->addText('handed');
	}

	private function either(string $name): Form
	{
		return $this[$name === '' ? 'first' : 'second'];
	}

	protected function createComponentFirst(): Form
	{
		$form = new Form();
		$form->addContainer('in')->addText('own');

		return $form;
	}

	protected function createComponentSecond(): Form
	{
		$form = new Form();
		$form->addContainer('in')->addText('own');

		return $form;
	}

	protected function createComponentThird(): Form
	{
		$form = new Form();
		$form->addContainer('in')->addText('own');

		return $form;
	}

	protected function createComponentNamed(): Form
	{
		$form = new Form();
		$form->addContainer('in')->addText('own');

		return $form;
	}

	protected function createComponentPlain(): Form
	{
		$form = new Form();
		$form->addContainer('in')->addText('own');

		return $form;
	}

}
