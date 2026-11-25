<?php declare(strict_types = 1);

namespace Tests\OriPhpstan\Nette\Integration\Forms\Tracing\Fixtures;

interface TracedFormFactory
{

	public function create(): TracedForm;

}
