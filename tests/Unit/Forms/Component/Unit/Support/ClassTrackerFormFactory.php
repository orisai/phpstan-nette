<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Unit\Forms\Component\Unit\Support;

use Tests\OriPhpstan\Nette\Doubles\Forms\Form\AppForm;

interface ClassTrackerFormFactory
{

	public function create(): AppForm;

}
