<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\Forms\Controls\TextInput;
use Nette\Forms\Form;

final class ReattachingInput extends TextInput
{

	public function __construct(Form $other)
	{
		parent::__construct();
		$this->monitor(Form::class, null, function (Form $form) use ($other): void {
			if ($form !== $other) {
				$form->removeComponent($this);
				$other->addComponent($this, 'input');
			}
		});
	}

}
