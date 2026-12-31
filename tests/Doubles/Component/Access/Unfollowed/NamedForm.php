<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Access\Unfollowed;

use Nette\Application\UI\Form;
use Nette\Forms\Container;
use function assert;

final class NamedForm extends Form
{

	public function extend(string $name): void
	{
		$container = $this[$name];
		assert($container instanceof Container);
		$container->addText('added');
		$this->addContainer($name)->addText('added');
		$created = $this->addContainer($name . 'Row');
		$created->addText('added');
	}

}
