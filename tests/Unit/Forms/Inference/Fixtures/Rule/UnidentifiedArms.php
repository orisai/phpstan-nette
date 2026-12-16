<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Form;

final class UnidentifiedArms
{

	public function ternary(bool $flag, Form $other): void
	{
		$form = new Form();
		$form->addText('x');
		$either = $flag ? $other : $form;
		$either['q']->getName();
	}

	public function coalesce(?Form $maybe): void
	{
		$form = new Form();
		$form->addText('x');
		$either = $maybe ?? $form;
		$either['q']->getName();
	}

	public function matched(int $number, Form $other): void
	{
		$form = new Form();
		$form->addText('x');
		$either = match ($number) {
			1 => $other,
			default => $form,
		};
		$either['q']->getName();
	}

	public function reassignedParameter(bool $flag, Form $either): void
	{
		$form = new Form();
		$form->addText('x');
		if ($flag) {
			$either = $form;
		}

		$both = $flag ? $form : $either;
		$both['q']->getName();
	}

	public function known(bool $flag): void
	{
		$form = new Form();
		$form->addText('x');
		$both = $flag ? $form : $this->make();
		$both['q']->getName();
	}

	private function make(): Form
	{
		$form = new Form();
		$form->addText('x');

		return $form;
	}

}
