<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Index\Fixtures;

trait NotificationLogTrait
{

}

trait NotificationFormTrait
{

	use NotificationLogTrait;

	public function attached(): void
	{
		$this['notification']->addText('note');
	}

}

class UsesNotificationForm
{

	use NotificationFormTrait;

}
