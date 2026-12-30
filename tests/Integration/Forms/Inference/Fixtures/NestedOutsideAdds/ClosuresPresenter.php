<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Inference\Fixtures\NestedOutsideAdds;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;
use function array_map;

final class ClosuresPresenter extends Presenter
{

	public function handleRead(): void
	{
		$form = $this['form'];
		array_map(static function (int $i) use ($form): void {
			$form['in']['added']; // possible
			$form['in']['nope']; // missing
		}, [1]);
		array_map(function (int $i): void {
			$this['form']['in']['added']; // possible
			$this['form']['in']['nope']; // missing
		}, [1]);
	}

	public function handleAdd(): void
	{
		$this['form']['in']->addText('added');
	}

	public function handleBuild(): void
	{
		$form = $this->form();
		array_map(static function (int $i) use ($form): void {
			$form['in']['built']; // missing
		}, [1]);
		$form['in']->addText('built');
		array_map(static function (int $i) use ($form): void {
			$form['in']['built']; // none
			$form['in']['nope']; // missing
		}, [1]);
	}

	protected function createComponentForm(): Form
	{
		return $this->form();
	}

	private function form(): Form
	{
		$form = new Form();
		$form->addContainer('in')->addText('own');

		return $form;
	}

}
