<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Fixtures\DumpType\Support;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

class UnresolvableFactory
{

	private AppForm $prebuilt;

	public function create(): AppForm
	{
		return $this->prebuilt;
	}

}
