<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class DecidedExistenceCheck extends Control
{

	protected function createComponentForm(): AppForm
	{
		$form = new AppForm();
		$form->addText('a');
		$form->addText('gone');

		return $form;
	}

	/** Reported by the rule of the forms */
	public function decided(): void
	{
		$form = $this['form'];
		$coalesce = $form['a'] ?? null;
		$isset = isset($form['a']);
		unset($form['gone']);
		$removed = isset($form['gone']);
	}

	/**
	 * PHPStan's own: an array beside the form, `??=`, an offset of what the form holds
	 *
	 * @param array{a: int} $array
	 */
	public function leftToPhpstan(array $array): void
	{
		$form = $this['form'];
		$both = isset($form['a'], $array['a']);
		$coalesce = $array['a'] ?? 1;
		$forms = ['f' => $form];
		$nested = isset($forms['f']['a']);
		$form['a'] ??= $form['gone'];
	}

}
