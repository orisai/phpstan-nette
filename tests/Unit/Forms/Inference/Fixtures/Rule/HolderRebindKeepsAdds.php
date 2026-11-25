<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Inference\Fixtures\Rule;

use Nette\Application\UI\Control;
use Nette\Forms\Form;
use function OriPhpstan\Nette\Forms\Testing\assertComponent;

// A variable holding a container is rebound: what was added through it before stays certain, and an add through the
// variable after a rebind, on some paths or on all, opens the container.
final class HolderRebindKeepsAdds extends Control
{

	public bool $flag = false;

	public function build(): void
	{
		$form = new Form();
		$box = $form->addContainer('box');
		$box->addText('kept');
		if ($this->flag) {
			$box = $form->getValues();
		}

		$other = $form->addContainer('other');
		$other->addText('before');
		if ($this->flag) {
			$other = new \Nette\Forms\Container();
		}

		$other->addText('after');
		$last = $form->addContainer('last');
		$last->addText('first');
		$last = new \Nette\Forms\Container();
		$last->addText('elsewhere');

		assertComponent($form, <<<'OUTPUT'
Nette\Forms\Form{
  box: Nette\Forms\Container{
    kept: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
  },
  last: Nette\Forms\Container{
    first: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
    ...<IComponent>,
  },
  other: Nette\Forms\Container{
    before: Nette\Forms\Controls\TextInput<bool|float|int|string|Stringable|null, string>,
    ...<IComponent>,
  },
}
OUTPUT);
	}

}
