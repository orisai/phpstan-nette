<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Latte\Bridge\Fixtures\App\OneLineBodies;

use Nette\Application\UI\Form;
use Nette\Application\UI\Presenter;

final class OneLineWiringPresenter extends Presenter
{

	public function processEdit(): void
	{
		$this->setView('saved');
	}

	protected function createComponentEditForm(): Form { $form = new Form(); $form->onSuccess[] = [$this, 'processEdit']; return $form; } } final class OneLineWiringDecoy { protected function createComponentEditForm(): Form { return new Form(); } }
