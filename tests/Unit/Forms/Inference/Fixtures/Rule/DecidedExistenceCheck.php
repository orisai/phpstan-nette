<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;
use Tests\OriPhpstan\Nette\Doubles\Forms\Form\FormContainer;
use function rand;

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
		$empty = empty($form['a']);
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
		$empty = empty($array['a']);
		$form['a'] ??= $form['gone'];
	}

	/** PHPStan's own: the condition around the check answers it, the form alone does not */
	public function guarded(): void
	{
		$form = new AppForm();
		if (rand(0, 1) === 1) {
			$form->addText('some');
		}

		if (isset($form['some'])) {
			$again = isset($form['some']);
			$coalesce = $form['some'] ?? null;
			$empty = empty($form['some']);
		}
	}

	/** A row by the rule of the forms alone, a joined path and a lookup by neither */
	public function rows(): void
	{
		$form = new AppForm();
		$form->addDynamic('rows', static function (FormContainer $row): void {
			$row->addText('name');
		});
		$isset = isset($form['rows'][0], $form['rows'][1]['name'], $form['rows-2']);
		$coalesce = $form['rows'][3] ?? null;
		$lookup = $form['rows']->getComponent('4', false) ?? null;
		if (isset($form['rows'][5])) {
			$again = isset($form['rows'][5]);
		}
	}

}
