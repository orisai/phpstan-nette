<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

interface PhoneBoxFactory
{

	public function create(bool $required): PhoneBox;

}
