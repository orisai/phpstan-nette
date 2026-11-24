<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Existence;

use Nette\Application\UI\Control;
use Nette\Application\UI\Form;
use stdClass;

final class OutsideAdder
{

	public function wire(OutsideAddedPresenter $presenter): void
	{
		$presenter->addComponent(new Control(), 'outside');
		new Form($presenter, 'formed');
	}

	public function write(OutsideAddedPresenter $presenter): void
	{
		$presenter['closure'] = static function (): void {
		};
		$presenter['object'] = new stdClass();
		$presenter['control'] = new Control();
		$presenter['either'] = $presenter->getName() === null ? new stdClass() : new Control();
		$data = ['a' => 1];
		$presenter['data'] = $data;
	}

}
