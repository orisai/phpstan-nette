<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Doubles\Component\Tracing;

use Nette\ComponentModel\IContainer;
use Nette\Forms\Controls\TextInput;

final class AttachesAndDetaches
{

	public function __construct(IContainer $container, TextInput $input)
	{
		$container->addComponent($input, 'input');
		$input->setRequired();
		$container->removeComponent($input);
	}

}
