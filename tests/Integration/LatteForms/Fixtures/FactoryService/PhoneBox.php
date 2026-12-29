<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

use Nette\Forms\Container;

/** @orisai-nette-component-generic */
final class PhoneBox extends Container
{

	public function __construct(bool $required)
	{
		$this->addSelect('prefix', 'Prefix', ['420' => '+420']);
		$number = $this->addText('number', 'Phone');
		if ($required) {
			$number->setRequired();
		}
	}

}
