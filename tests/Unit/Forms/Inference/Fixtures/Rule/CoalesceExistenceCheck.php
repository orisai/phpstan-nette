<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class CoalesceExistenceCheck extends Control
{

	public bool $flag = false;

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('a');
		if ($this->flag) {
			$form->addText('maybe');
		}

		return $form;
	}

	public function read(CoalesceExistenceCheckOwner $owner): void
	{
		$own = $this['form']['nope'] ?? null;
		$bare = $owner['form']['nope'] ?? null;
		$form = new AppForm();
		$form->addText('a');
		$local = $form['nope'] ?? null;
		$held = $this['form']['a'] ?? null;
		$maybe = $this['form']['maybe'] ?? null;
		$inner = $owner['nope']['a'] ?? null;
	}

}
