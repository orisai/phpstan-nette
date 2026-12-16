<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

final class LoopAddReads
{

	/**
	 * @param list<int> $items
	 */
	public function foreachAddsAfterTheRead(array $items): void
	{
		$form = new AppForm();
		foreach ($items as $item) {
			$form['a'];
			$form->addText('a');
		}
	}

	public function forAddsInTheFirstRound(): void
	{
		$form = new AppForm();
		for ($i = 0; $i < 2; $i++) {
			if ($i === 1) {
				$form['b'];
			}

			if ($i === 0) {
				$form->addText('b');
			}
		}
	}

	public function whileAddsByAFlag(bool $again): void
	{
		$form = new AppForm();
		$first = true;
		while ($again) {
			if (!$first) {
				$form['c'];
			}

			$form->addText('c');
			$first = false;
		}
	}

	public function neverAdded(bool $again): void
	{
		$form = new AppForm();
		while ($again) {
			$form['d'];
			$form->addText('e');
		}
	}

}
