<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\LatteForms\Fixtures\FactoryService;

interface ProfileBuilderFactory
{

	public function create(): ProfileBuilder;

}
