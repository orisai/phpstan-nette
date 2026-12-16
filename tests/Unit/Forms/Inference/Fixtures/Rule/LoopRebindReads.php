<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class LoopRebindReads
{

	public function rebindToParameter(bool $again, AppForm $other): void
	{
		$form = new AppForm();
		$form->addText('a');
		while ($again) {
			$form['b'];
			$form = $other;
		}
	}

	public function rebindToKnown(bool $again): void
	{
		$other = new AppForm();
		$other->addText('b');
		$form = new AppForm();
		$form->addText('a');
		while ($again) {
			$form['b'];
			$form = $other;
		}
	}

	public function laterIteration(AppForm $other): void
	{
		$form = new AppForm();
		$form->addText('a');
		for ($i = 0; $i < 2; $i++) {
			if ($i === 1) {
				$form['b'];
			}

			$form = $other;
		}
	}

}
